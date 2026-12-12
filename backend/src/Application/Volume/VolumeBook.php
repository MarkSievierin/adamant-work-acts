<?php

declare(strict_types=1);

namespace App\Application\Volume;

use App\Entity\ConfirmedWork;
use App\Entity\EstimateLine;
use App\Entity\Proposal;
use App\Repository\ConfirmedWorkRepository;
use App\Repository\VolumeRepository;
use App\Rule\RuleCode;
use App\Rule\RuleViolation;
use BcMath\Number;
use Psr\Clock\ClockInterface;

/**
 * The only writer of confirmed volume. It must be called inside EstimateTransaction.
 */
final readonly class VolumeBook
{
    public function __construct(
        private VolumeRepository $volumes,
        private ConfirmedWorkRepository $works,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Sets the volume of the proposal: adds it, or replaces what was confirmed before.
     *
     * @param Number|null $acknowledgedExcess the excess over the estimate that the engineer has seen and accepted
     */
    public function set(Proposal $owner, EstimateLine $line, Number $qty, ?Number $acknowledgedExcess): void
    {
        if ($qty <= 0) {
            throw new RuleViolation(RuleCode::InvalidQuantity, 'Кількість має бути більшою за нуль.');
        }

        $volume = $this->volumes->ofLine($line);
        $previous = $this->works->activeOf($owner);
        $confirmed = $volume->confirmed + $qty;

        if (null !== $previous) {
            if ($previous->estimateLine === $line) {
                $confirmed -= $previous->qty;
            } else {
                $previousVolume = $this->volumes->ofLine($previous->estimateLine);
                self::assertCoversActs($previous->estimateLine, $previousVolume->confirmed - $previous->qty, $previousVolume->inActs);
            }
        }
        self::assertCoversActs($line, $confirmed, $volume->inActs);

        $excess = $confirmed - $volume->planned;
        if ($excess <= 0) {
            $excess = null;
        } elseif (null === $acknowledgedExcess || 0 !== $excess->compare($acknowledgedExcess)) {
            throw new RuleViolation(
                RuleCode::OverEstimate,
                \sprintf('Рядок %d: понад кошторис на %s %s. Підтвердьте перевищення.', $line->lineNo, self::format($excess), $line->unit),
                ['line_no' => $line->lineNo, 'over_by' => self::format($excess)],
            );
        }

        $now = $this->clock->now();
        $previous?->revoke($now);
        $this->works->add(new ConfirmedWork($owner, $line, $qty, $excess, $now));
    }

    public function remove(Proposal $owner): void
    {
        $work = $this->works->activeOf($owner);
        if (null === $work) {
            return;
        }

        $volume = $this->volumes->ofLine($work->estimateLine);
        self::assertCoversActs($work->estimateLine, $volume->confirmed - $work->qty, $volume->inActs);

        $work->revoke($this->clock->now());
    }

    private static function assertCoversActs(EstimateLine $line, Number $confirmed, Number $inActs): void
    {
        if ($confirmed < $inActs) {
            throw new RuleViolation(
                RuleCode::BelowActs,
                \sprintf('Рядок %d: в актах уже %s %s, підтвердженого не може стати менше.', $line->lineNo, self::format($inActs), $line->unit),
                ['line_no' => $line->lineNo, 'in_acts' => self::format($inActs)],
            );
        }
    }

    /**
     * 25.000 from the database is 25 for the engineer.
     */
    private static function format(Number $number): string
    {
        $text = (string) $number;

        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }
}
