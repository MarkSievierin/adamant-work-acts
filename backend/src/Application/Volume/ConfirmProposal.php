<?php

declare(strict_types=1);

namespace App\Application\Volume;

use App\Application\EstimateTransaction;
use App\Entity\ConfirmedWork;
use App\Entity\Estimate;
use App\Entity\Proposal;
use App\Enum\ProposalKind;
use App\Enum\ProposalStatus;
use App\Repository\ConfirmedWorkRepository;
use App\Repository\ProposalRepository;
use App\Rule\RuleCode;
use App\Rule\RuleViolation;
use BcMath\Number;
use Psr\Clock\ClockInterface;

/**
 * Counts a proposal as volume. The engineer decides, so the kind given by the model does not matter,
 * except for a correction, which replaces the volume of its original.
 */
final readonly class ConfirmProposal
{
    public function __construct(
        private EstimateTransaction $transaction,
        private ProposalRepository $proposals,
        private ConfirmedWorkRepository $works,
        private VolumeBook $volumeBook,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param int|null    $estimateLineId null to keep the line of the proposal
     * @param Number|null $qty            null to keep the quantity of the proposal
     */
    public function __invoke(int $proposalId, ?int $estimateLineId = null, ?Number $qty = null, ?Number $acknowledgedExcess = null): void
    {
        $this->transaction->run(
            $this->proposals->estimateIdOf($proposalId),
            function (Estimate $estimate) use ($proposalId, $estimateLineId, $qty, $acknowledgedExcess): void {
                $proposal = $this->proposals->get($proposalId);
                $proposal->confirm($this->clock->now());

                $corrected = $this->correctedVolume($proposal);
                $line = null !== $estimateLineId ? $estimate->line($estimateLineId) : $corrected->estimateLine ?? $proposal->estimateLine;
                $qty ??= $proposal->qty;
                if (null === $line || null === $qty) {
                    throw new RuleViolation(RuleCode::Incomplete, 'Вкажіть рядок кошторису й кількість.');
                }

                $this->volumeBook->set($corrected->proposal ?? $proposal, $line, $qty, $acknowledgedExcess);
            },
        );
    }

    private function correctedVolume(Proposal $proposal): ?ConfirmedWork
    {
        $original = $proposal->relatedProposal;
        if (ProposalKind::Correction !== $proposal->kind || null === $original) {
            return null;
        }
        if (ProposalKind::Correction === $original->kind) {
            throw new RuleViolation(RuleCode::CorrectionOfCorrection, 'Це виправлення іншого виправлення. Змініть підтверджену кількість самостійно.');
        }
        if (ProposalStatus::Pending === $original->status) {
            throw new RuleViolation(
                RuleCode::OriginalPending,
                \sprintf('Спочатку вирішіть щодо повідомлення %s.', $original->chatMessage->externalId),
                ['message' => $original->chatMessage->externalId],
            );
        }

        // Null for a rejected original: then the correction counts on its own.
        return $this->works->activeOf($original);
    }
}
