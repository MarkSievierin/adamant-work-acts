<?php

declare(strict_types=1);

namespace App\Application\Volume;

use App\Application\EstimateTransaction;
use App\Entity\Estimate;
use App\Entity\Proposal;
use App\Enum\MessageProcessor;
use App\Enum\ProposalKind;
use App\Repository\ChatMessageRepository;
use App\Repository\ProposalRepository;
use App\Rule\Quantity;
use App\Rule\RuleCode;
use App\Rule\RuleViolation;
use BcMath\Number;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * The engineer adds what the model missed, or works without the model.
 * The proposal still has to be confirmed, like any other.
 *
 * The message becomes processed: otherwise the next extraction would propose the same work again.
 */
final readonly class AddProposal
{
    public function __construct(
        private EstimateTransaction $transaction,
        private ChatMessageRepository $messages,
        private ProposalRepository $proposals,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param int|null $estimateLineId null for an extra work, which needs a description instead
     *
     * @return int the id of the proposal
     */
    public function __invoke(int $chatMessageId, ?int $estimateLineId, Number $qty, ?string $unit = null, ?string $description = null): int
    {
        Quantity::assertValid($qty);
        if (null === $estimateLineId && '' === trim($description ?? '')) {
            throw new RuleViolation(RuleCode::Incomplete, 'Вкажіть рядок кошторису або опис додаткової роботи.');
        }

        $unit = trim($unit ?? '');

        return $this->transaction->run(
            $this->messages->estimateIdOf($chatMessageId),
            function (Estimate $estimate) use ($chatMessageId, $estimateLineId, $qty, $unit, $description): int {
                $message = $this->messages->get($chatMessageId);
                $proposal = new Proposal(
                    $message,
                    extractionRun: null,
                    kind: null !== $estimateLineId ? ProposalKind::Work : ProposalKind::Extra,
                    createdAt: $this->clock->now(),
                    estimateLine: null !== $estimateLineId ? $estimate->line($estimateLineId) : null,
                    qty: $qty,
                    unit: '' === $unit ? null : $unit,
                    description: $description,
                );
                $this->proposals->add($proposal);
                $message->finish(MessageProcessor::Engineer);
                $this->entityManager->flush();

                return (int) $proposal->id;
            },
        );
    }
}
