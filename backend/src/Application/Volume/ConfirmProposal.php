<?php

declare(strict_types=1);

namespace App\Application\Volume;

use App\Application\EstimateTransaction;
use App\Entity\ConfirmedWork;
use App\Entity\Estimate;
use App\Entity\EstimateLine;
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
 * except for a correction: it replaces the volume of its original and of earlier corrections.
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

                $original = ProposalKind::Correction === $proposal->kind ? $proposal->relatedProposal : null;
                $replaced = null !== $original ? $this->volumeToCorrect($original) : null;

                $line = null !== $estimateLineId ? $estimate->line($estimateLineId) : self::proposedLine($proposal, $original, $replaced);
                $qty ??= $proposal->qty;
                if (null === $line || null === $qty) {
                    throw new RuleViolation(RuleCode::Incomplete, 'Вкажіть рядок кошторису й кількість.');
                }

                $this->volumeBook->set($proposal, $line, $qty, $acknowledgedExcess, $replaced);
            },
        );
    }

    /**
     * @return ConfirmedWork|null null when the original was rejected and nothing replaced it yet
     */
    private function volumeToCorrect(Proposal $original): ?ConfirmedWork
    {
        if (ProposalKind::Correction === $original->kind) {
            throw new RuleViolation(RuleCode::CorrectionOfCorrection, 'Це виправлення іншого виправлення. Змініть підтверджену кількість самостійно.');
        }
        if (ProposalStatus::Pending === $original->status) {
            throw new RuleViolation(
                RuleCode::OriginalPending,
                \sprintf('Спочатку вирішіть щодо %s: %s.', $original->chatMessage->externalId, $original->summary()),
                ['message' => $original->chatMessage->externalId, 'proposal_id' => (int) $original->id],
            );
        }

        $work = $this->works->activeInGroupOf($original);
        if (null === $work && ProposalStatus::Confirmed === $original->status) {
            throw new RuleViolation(
                RuleCode::NothingToCorrect,
                'Початкову пропозицію закрито без обсягу за кошторисом, тож виправляти нічого. Відхиліть виправлення або додайте обсяг вручну.',
            );
        }

        return $work;
    }

    /**
     * A correction that repeats the line of its original says nothing about the line,
     * so the choice of the engineer stays.
     */
    private static function proposedLine(Proposal $proposal, ?Proposal $original, ?ConfirmedWork $replaced): ?EstimateLine
    {
        if (null !== $proposal->estimateLine && $proposal->estimateLine !== $original?->estimateLine) {
            return $proposal->estimateLine;
        }

        return $replaced->estimateLine ?? $original?->estimateLine;
    }
}
