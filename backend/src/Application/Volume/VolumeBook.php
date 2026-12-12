<?php

declare(strict_types=1);

namespace App\Application\Volume;

use App\Entity\ConfirmedWork;
use App\Entity\EstimateLine;
use App\Entity\Proposal;
use App\Number\Decimal;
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
final readonly class VolumeBook
{
    public function __construct(
        private VolumeRepository $volumes,
        private ConfirmedWorkRepository $works,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param Number|null        $acknowledgedExcess the excess over the estimate that the engineer has seen and accepted
     * @param ConfirmedWork|null $replaced           the earlier volume that this one replaces
     */
    public function set(Proposal $proposal, EstimateLine $line, Number $qty, ?Number $acknowledgedExcess, ?ConfirmedWork $replaced = null): void
    {
        Quantity::assertPositive($qty);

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
