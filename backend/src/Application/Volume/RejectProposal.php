<?php

declare(strict_types=1);

namespace App\Application\Volume;

use App\Application\EstimateTransaction;
use App\Enum\ProposalKind;
use App\Enum\ProposalStatus;
use App\Repository\ConfirmedWorkRepository;
use App\Repository\ExtraWorkRepository;
use App\Repository\ProposalRepository;
use App\Rule\RuleCode;
use App\Rule\RuleViolation;
use Psr\Clock\ClockInterface;

final readonly class RejectProposal
{
    public function __construct(
        private EstimateTransaction $transaction,
        private ProposalRepository $proposals,
        private ConfirmedWorkRepository $works,
        private ExtraWorkRepository $extraWorks,
        private VolumeBook $volumeBook,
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
            if (ProposalKind::Correction === $proposal->kind
                && ProposalStatus::Confirmed === $proposal->status
                && ProposalStatus::Confirmed === $proposal->relatedProposal?->status
            ) {
                throw new RuleViolation(RuleCode::OriginalConfirmed, 'Виправлення замінило підтверджений обсяг. Змініть кількість або спочатку відхиліть початкову пропозицію.');
            }

            $proposal->reject($this->clock->now());
            $work = $this->works->activeOf($proposal);
            if (null !== $work) {
                $this->volumeBook->revoke($work);
            }
        });
    }
}
