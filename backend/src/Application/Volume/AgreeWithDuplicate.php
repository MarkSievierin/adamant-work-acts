<?php

declare(strict_types=1);

namespace App\Application\Volume;

use App\Application\EstimateTransaction;
use App\Enum\ProposalKind;
use App\Enum\ProposalStatus;
use App\Repository\ConfirmedWorkRepository;
use App\Repository\ProposalRepository;
use App\Rule\RuleCode;
use App\Rule\RuleViolation;
use Psr\Clock\ClockInterface;

/**
 * The engineer agrees that the work was already reported, so no volume is added.
 * To count it anyway, use ConfirmProposal.
 */
final readonly class AgreeWithDuplicate
{
    public function __construct(
        private EstimateTransaction $transaction,
        private ProposalRepository $proposals,
        private ConfirmedWorkRepository $works,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(int $proposalId): void
    {
        $this->transaction->run($this->proposals->estimateIdOf($proposalId), function () use ($proposalId): void {
            $proposal = $this->proposals->get($proposalId);
            if (ProposalKind::Duplicate !== $proposal->kind) {
                throw new RuleViolation(RuleCode::NotDuplicate, 'Ця пропозиція не позначена як дубль.');
            }

            $original = $proposal->relatedProposal;
            $original?->assertDecided();
            // A rejected proposal may still have volume: from its correction.
            if (ProposalStatus::Rejected === $original?->status && null === $this->works->activeInGroupOf($original->groupRoot())) {
                throw new RuleViolation(RuleCode::OriginalRejected, 'Пропозицію, яку повторює цей дубль, відхилено. Якщо роботу вже зараховано з іншого повідомлення, відхиліть і дубль. Якщо ні, зарахуйте її.');
            }

            $proposal->confirm($this->clock->now());
        });
    }
}
