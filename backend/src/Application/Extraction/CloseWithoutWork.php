<?php

declare(strict_types=1);

namespace App\Application\Extraction;

use App\Application\EstimateTransaction;
use App\Entity\Proposal;
use App\Enum\MessageExtractionStatus;
use App\Enum\MessageProcessor;
use App\Enum\ProposalKind;
use App\Repository\ChatMessageRepository;
use App\Repository\ProposalRepository;
use App\Rule\RuleCode;
use App\Rule\RuleViolation;
use Psr\Clock\ClockInterface;

/**
 * The engineer says that a message has no work, so the model is not asked about it again.
 * A wrong click is repaired with AddProposal.
 */
final readonly class CloseWithoutWork
{
    public function __construct(
        private EstimateTransaction $transaction,
        private ChatMessageRepository $messages,
        private ProposalRepository $proposals,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(int $chatMessageId): void
    {
        $this->transaction->run($this->messages->estimateIdOf($chatMessageId), function () use ($chatMessageId): void {
            $message = $this->messages->get($chatMessageId);
            if (MessageExtractionStatus::Done === $message->extractionStatus) {
                throw new RuleViolation(RuleCode::AlreadyProcessed, 'Це повідомлення вже оброблено. Оновіть сторінку.');
            }

            $this->proposals->add(new Proposal(
                $message,
                extractionRun: null,
                kind: ProposalKind::None,
                createdAt: $this->clock->now(),
                reason: 'Позначено інженером: робіт немає.',
            ));
            $message->finish(MessageProcessor::Engineer);
        });
    }
}
