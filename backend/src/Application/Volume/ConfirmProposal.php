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
use App\Repository\ExtraWorkRepository;
use App\Repository\ProposalRepository;
use App\Rule\RuleCode;
use App\Rule\RuleViolation;
use App\Volume\VolumeLedger;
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
        private ExtraWorkRepository $extraWorks,
        private VolumeLedger $volumeLedger,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param int|null    $estimateLineId null to keep the line of the proposal
     * @param Number|null $qty            null to keep the quantity of the proposal
     * @param bool        $separateWork   count it although the same text was already counted from a forward or its original
     */
    public function __invoke(int $proposalId, ?int $estimateLineId = null, ?Number $qty = null, ?Number $acknowledgedExcess = null, bool $separateWork = false): void
    {
        $this->transaction->run(
            $this->proposals->estimateIdOf($proposalId),
            function (Estimate $estimate) use ($proposalId, $estimateLineId, $qty, $acknowledgedExcess, $separateWork): void {
                $proposal = $this->proposals->get($proposalId);
                $proposal->confirm($this->clock->now());
                if (ProposalKind::Duplicate === $proposal->kind) {
                    $proposal->relatedProposal?->assertDecided();
                }

                $original = ProposalKind::Correction === $proposal->kind ? $proposal->relatedProposal : null;
                $replaced = null !== $original ? $this->volumeToCorrect($original) : null;

                $line = null !== $estimateLineId ? $estimate->line($estimateLineId) : self::proposedLine($proposal, $original, $replaced);
                $qty ??= $proposal->qty;
                if (null === $line || null === $qty) {
                    throw new RuleViolation(RuleCode::Incomplete, 'Вкажіть рядок кошторису й кількість.');
                }

                $this->volumeLedger->set($proposal, $line, $qty, $acknowledgedExcess, $replaced, $separateWork);
            },
        );
    }

    /**
     * @return ConfirmedWork|null null when the original was rejected and nothing replaced it yet
     */
    private function volumeToCorrect(Proposal $original): ?ConfirmedWork
    {
        if (ProposalKind::Correction === $original->kind) {
            throw self::correctionOfCorrection();
        }
        $original->assertDecided();

        $work = $this->works->activeInGroupOf($original);
        if (null === $work) {
            $this->assertCountsOnItsOwn($original);
        }

        return $work;
    }

    /**
     * Without volume to replace, a correction adds its own. That is right only for rejected work
     * that nothing else has counted.
     */
    private function assertCountsOnItsOwn(Proposal $original): void
    {
        if ($this->extraWorks->existsFor($original)) {
            throw new RuleViolation(
                RuleCode::NothingToCorrect,
                'Початкову пропозицію прийнято як додаткову роботу. Відхиліть виправлення, а нову кількість запишіть у примітці до додаткової роботи.',
            );
        }
        // A question that refers to a work is a correction of it to zero.
        if (ProposalKind::Question === $original->kind && null !== $original->relatedProposal) {
            throw self::correctionOfCorrection();
        }
        if (ProposalStatus::Confirmed === $original->status || ProposalKind::Duplicate === $original->kind) {
            throw new RuleViolation(
                RuleCode::NothingToCorrect,
                'Це виправлення дубля, який не додав обсягу. Відхиліть виправлення. Якщо кількість справді інша, змініть її в підтвердженому обсязі, а якщо роботу ще не зараховано, додайте її вручну.',
            );
        }

        foreach ($this->proposals->duplicatesOfGroup($original) as $duplicate) {
            $counted = $this->works->activeInGroupOf($duplicate)?->proposal;
            if (null !== $counted) {
                $message = $counted->chatMessage->externalId;
                throw new RuleViolation(
                    RuleCode::AlreadyCounted,
                    \sprintf('Дубль цієї роботи вже зараховано з %s. Якщо це та сама робота, змініть кількість там, а виправлення відхиліть. Якщо інша, додайте її вручну.', $message),
                    ['message' => $message, 'proposal_id' => (int) $counted->id],
                );
            }
        }
    }

    private static function correctionOfCorrection(): RuleViolation
    {
        return new RuleViolation(RuleCode::CorrectionOfCorrection, 'Це виправлення іншого виправлення, його не можна підтвердити. Якщо роботу вже зараховано, змініть її кількість. Якщо ні, додайте роботу вручну. Якщо це додаткова робота, запишіть нову кількість у примітці до неї.');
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
