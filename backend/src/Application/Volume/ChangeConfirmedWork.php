<?php

declare(strict_types=1);

namespace App\Application\Volume;

use App\Application\EstimateTransaction;
use App\Entity\Estimate;
use App\Repository\ConfirmedWorkRepository;
use App\Rule\RuleCode;
use App\Rule\RuleViolation;
use App\Volume\VolumeLedger;
use BcMath\Number;

final readonly class ChangeConfirmedWork
{
    public function __construct(
        private EstimateTransaction $transaction,
        private ConfirmedWorkRepository $works,
        private VolumeLedger $volumeLedger,
    ) {
    }

    /**
     * @param int|null    $estimateLineId null to keep the line
     * @param Number|null $qty            null to keep the quantity
     * @param bool        $separateWork   see ConfirmProposal, for a move to another line
     */
    public function __invoke(int $confirmedWorkId, ?int $estimateLineId = null, ?Number $qty = null, ?Number $acknowledgedExcess = null, bool $separateWork = false): void
    {
        $this->transaction->run(
            $this->works->estimateIdOf($confirmedWorkId),
            function (Estimate $estimate) use ($confirmedWorkId, $estimateLineId, $qty, $acknowledgedExcess, $separateWork): void {
                $work = $this->works->get($confirmedWorkId);
                if (null !== $work->revokedAt) {
                    throw new RuleViolation(RuleCode::AlreadyRevoked, 'Цей обсяг уже змінено. Оновіть сторінку.');
                }

                $line = null !== $estimateLineId ? $estimate->line($estimateLineId) : $work->estimateLine;
                $qty ??= $work->qty;
                if ($line === $work->estimateLine && 0 === $qty->compare($work->qty)) {
                    // The history must not show a change that did not happen.
                    return;
                }

                $this->volumeLedger->set(
                    $work->proposal,
                    $line,
                    $qty,
                    $acknowledgedExcess,
                    replaced: $work,
                    separateWork: $separateWork,
                );
            },
        );
    }
}
