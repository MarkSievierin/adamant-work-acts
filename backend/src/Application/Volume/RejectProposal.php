<?php

declare(strict_types=1);

namespace App\Application\Volume;

use App\Application\EstimateTransaction;
use App\Entity\Proposal;
use App\Enum\ProposalStatus;
use App\Repository\ConfirmedWorkRepository;
use App\Repository\ExtraWorkRepository;
use App\Repository\ProposalRepository;
use App\Rule\RuleCode;
use App\Rule\RuleViolation;
use App\Volume\VolumeLedger;
use Psr\Clock\ClockInterface;

final readonly class RejectProposal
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

    public function __invoke(int $proposalId): void
    {
        $this->transaction->run($this->proposals->estimateIdOf($proposalId), function () use ($proposalId): void {
            $proposal = $this->proposals->get($proposalId);

            if ($this->extraWorks->existsFor($proposal)) {
                throw new RuleViolation(RuleCode::ExtraWorkAccepted, 'Пропозицію вже прийнято як додаткову роботу.');
            }

            $work = $this->works->activeOf($proposal);
            if (null !== $work && $this->proposals->hasOtherConfirmedInGroup($proposal)) {
                throw new RuleViolation(
                    RuleCode::OtherDecisionConfirmed,
                    'Це виправлення замінило інший підтверджений обсяг. Змініть кількість або спочатку відхиліть попередні пропозиції.',
                );
            }

            if (null !== $work) {
                $this->assertNoClosedDuplicates($proposal->groupRoot());
            }

            $proposal->reject($this->clock->now());
            if (null !== $work) {
                $this->volumeLedger->revoke($work);
            }
        });
    }

    /**
     * A duplicate is closed because this work is counted. Without the work, both reports would be lost.
     */
    private function assertNoClosedDuplicates(Proposal $root): void
    {
        foreach ($this->proposals->duplicatesOfGroup($root) as $duplicate) {
            if (ProposalStatus::Confirmed === $duplicate->status
                && null === $this->works->activeInGroupOf($duplicate)
                && !$this->extraWorks->existsFor($duplicate)
                && (null === $duplicate->relatedProposal || !$this->extraWorks->existsFor($duplicate->relatedProposal))
            ) {
                $message = $duplicate->chatMessage->externalId;
                throw new RuleViolation(
                    RuleCode::DuplicateClosed,
                    \sprintf('Через цю роботу закрито дубль із %s. Якщо роботи справді не було, спочатку відхиліть дубль.', $message),
                    ['message' => $message, 'proposal_id' => (int) $duplicate->id],
                );
            }
        }
    }
}
