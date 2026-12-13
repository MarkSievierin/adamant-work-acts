<?php

declare(strict_types=1);

namespace App\Application\Act;

use App\Application\EstimateTransaction;
use App\Entity\Act;
use App\Entity\Estimate;
use App\Entity\EstimateLine;
use App\Number\Decimal;
use App\Repository\ActRepository;
use App\Repository\VolumeRepository;
use App\Rule\RuleCode;
use App\Rule\RuleViolation;
use BcMath\Number;
use Psr\Clock\ClockInterface;

final readonly class ComposeAct
{
    public function __construct(
        private EstimateTransaction $transaction,
        private ActRepository $acts,
        private VolumeRepository $volumes,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param list<array{estimateLineId: int, qty: Number}> $lines in the order of the document
     *
     * @return int the id of the new draft
     */
    public function __invoke(int $estimateId, \DateTimeImmutable $dateFrom, \DateTimeImmutable $dateTo, array $lines): int
    {
        $act = $this->transaction->run($estimateId, function (Estimate $estimate) use ($dateFrom, $dateTo, $lines): Act {
            $volumes = $this->volumes->ofEstimate((int) $estimate->id);
            $taken = [];
            foreach ($lines as ['estimateLineId' => $estimateLineId, 'qty' => $qty]) {
                $line = $estimate->line($estimateLineId);
                self::assertAvailable($line, $qty, $volumes[$estimateLineId]->available);
                $taken[] = ['line' => $line, 'qty' => $qty];
            }

            $act = new Act($estimate, $this->acts->nextNumber($estimate), $dateFrom, $dateTo, $taken, $this->clock->now());
            $this->acts->add($act);

            return $act;
        });

        return (int) $act->id;
    }

    /**
     * One line at a time is enough: the act refuses a line that is listed twice.
     */
    private static function assertAvailable(EstimateLine $line, Number $qty, Number $available): void
    {
        if ($qty > $available) {
            $left = Decimal::format($available);
            throw new RuleViolation(
                RuleCode::OverAvailable,
                \sprintf('Рядок %d: доступно %s %s, в акт не можна взяти %s.', $line->lineNo, $left, $line->unit, Decimal::format($qty)),
                ['line_no' => $line->lineNo, 'available' => $left],
            );
        }
    }
}
