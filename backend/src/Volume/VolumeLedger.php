<?php

declare(strict_types=1);

namespace App\Volume;

use App\Entity\ConfirmedWork;
use App\Entity\EstimateLine;
use App\Entity\Proposal;
use App\Enum\ProposalKind;
use App\Number\Decimal;
use App\Repository\ChatMessageRepository;
use App\Repository\ConfirmedWorkRepository;
use App\Repository\VolumeRepository;
use App\Rule\Quantity;
use App\Rule\RuleCode;
use App\Rule\RuleViolation;
use BcMath\Number;
use Psr\Clock\ClockInterface;

/**
 * The only writer of confirmed volume. It must be called inside EstimateTransaction.
 */
final readonly class VolumeLedger
{
    public function __construct(
        private VolumeRepository $volumes,
        private ConfirmedWorkRepository $works,
        private ChatMessageRepository $messages,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param Number|null        $acknowledgedExcess the excess over the estimate that the engineer has seen and accepted
     * @param ConfirmedWork|null $replaced           the earlier volume that this one replaces
     * @param bool               $separateWork       the engineer says that it is not the work that is already counted
     */
    public function set(Proposal $proposal, EstimateLine $line, Number $qty, ?Number $acknowledgedExcess, ?ConfirmedWork $replaced = null, bool $separateWork = false): void
    {
        Quantity::assertValid($qty);
        if (!$separateWork) {
            $this->assertNotCountedFromCopy($proposal, $line, $replaced);
            $this->assertNotCountedAroundAQuestion($proposal, $line, $replaced);
        }

        $volume = $this->volumes->ofLine($line);
        $confirmed = $volume->confirmed + $qty;
        if ($replaced?->estimateLine === $line) {
            $confirmed -= $replaced->qty;
        } elseif (null !== $replaced) {
            $this->assertCanBeTaken($replaced);
        }
        self::assertCoversActs($line, $confirmed, $volume->inActs);

        $excess = $confirmed - $volume->planned;
        if ($excess <= 0) {
            $excess = null;
        } elseif ($excess >= Quantity::limit()) {
            throw new RuleViolation(
                RuleCode::InvalidQuantity,
                \sprintf('Рядок %d: разом із підтвердженим кількість завелика.', $line->lineNo),
                ['line_no' => $line->lineNo],
            );
        } elseif (null === $acknowledgedExcess || 0 !== $excess->compare($acknowledgedExcess)) {
            $overBy = Decimal::format($excess);
            throw new RuleViolation(
                RuleCode::OverEstimate,
                \sprintf('Рядок %d: понад кошторис на %s %s. Підтвердьте перевищення.', $line->lineNo, $overBy, $line->unit),
                ['line_no' => $line->lineNo, 'over_by' => $overBy],
            );
        }

        $now = $this->clock->now();
        $replaced?->revoke($now);
        $this->works->add(new ConfirmedWork($proposal, $line, $qty, $excess, $now));
    }

    public function revoke(ConfirmedWork $work): void
    {
        $this->assertCanBeTaken($work);
        $work->revoke($this->clock->now());
    }

    /**
     * A forward repeats an old text, so its work is usually counted already. Not always:
     * the foreman may forward the text about new work, so the engineer decides.
     */
    private function assertNotCountedFromCopy(Proposal $proposal, EstimateLine $line, ?ConfirmedWork $replaced): void
    {
        $messages = [];
        // A correction brings its own text, even when it only replaces volume. A changed quantity brings nothing new.
        if ($replaced?->proposal !== $proposal || $replaced->estimateLine !== $line) {
            $messages[] = $proposal->chatMessage;
        }
        if ($replaced?->estimateLine !== $line) {
            $messages[] = $proposal->groupRoot()->chatMessage;
        }

        $names = $counted = [];
        foreach ($messages as $message) {
            foreach ($this->messages->copiesOf($message) as $copy) {
                foreach ($this->works->activeOfMessage($copy) as $work) {
                    if ($work->estimateLine === $line && $work !== $replaced) {
                        $names[(int) $copy->id] = $copy->externalId;
                        $counted[(int) $work->id] = $work->qty;
                    }
                }
            }
        }
        if ([] === $counted) {
            return;
        }

        $names = implode(', ', $names);
        $qty = Decimal::format(array_reduce($counted, static fn (Number $sum, Number $qty) => $sum + $qty, new Number(0)));
        throw new RuleViolation(
            RuleCode::ForwardCounted,
            \sprintf('Рядок %d: за повідомленням %s з тим самим текстом уже зараховано %s %s. Якщо це та сама робота, залиште тільки одну з пропозицій. Якщо інша, підтвердьте, що це окрема робота.', $line->lineNo, $names, $qty, $line->unit),
            ['line_no' => $line->lineNo, 'message' => $names, 'qty' => $qty],
        );
    }

    /**
     * A question often means that it is not clear which work is meant. So its answer can be about work that is
     * counted already, in either order: a question after the work, or earlier work after the question.
     * Other work on a counted line is normal and is not asked about.
     */
    private function assertNotCountedAroundAQuestion(Proposal $proposal, EstimateLine $line, ?ConfirmedWork $replaced): void
    {
        if ($replaced?->estimateLine === $line) {
            return;
        }
        $works = $this->works->activeOnLine($line);
        $root = $proposal->groupRoot();
        if (ProposalKind::Question !== $root->kind) {
            $works = array_filter($works, static function (ConfirmedWork $work) use ($root): bool {
                $counted = $work->proposal->groupRoot();

                return ProposalKind::Question === $counted->kind && $counted->chatMessage->sentAt >= $root->chatMessage->sentAt;
            });
        }
        if ([] === $works) {
            return;
        }

        $names = implode(', ', array_unique(array_map(static fn (ConfirmedWork $work) => $work->proposal->chatMessage->externalId, $works)));
        $qty = Decimal::format(array_reduce($works, static fn (Number $sum, ConfirmedWork $work) => $sum + $work->qty, new Number(0)));
        throw new RuleViolation(
            RuleCode::LineCounted,
            \sprintf('Рядок %d: уже зараховано %s %s (%s). Якщо це та сама робота або її виправлення, змініть кількість там, а цю пропозицію відхиліть. Якщо інша, підтвердьте, що це окрема робота.', $line->lineNo, $qty, $line->unit, $names),
            ['line_no' => $line->lineNo, 'message' => $names, 'qty' => $qty],
        );
    }

    private function assertCanBeTaken(ConfirmedWork $work): void
    {
        $volume = $this->volumes->ofLine($work->estimateLine);
        self::assertCoversActs($work->estimateLine, $volume->confirmed - $work->qty, $volume->inActs);
    }

    private static function assertCoversActs(EstimateLine $line, Number $confirmed, Number $inActs): void
    {
        if ($confirmed < $inActs) {
            $held = Decimal::format($inActs);
            throw new RuleViolation(
                RuleCode::BelowActs,
                \sprintf('Рядок %d: в актах уже %s %s, підтвердженого не може стати менше.', $line->lineNo, $held, $line->unit),
                ['line_no' => $line->lineNo, 'in_acts' => $held],
            );
        }
    }
}
