<?php

declare(strict_types=1);

namespace App\Application\Volume;

use App\Entity\Proposal;
use App\Enum\ProposalKind;
use App\Repository\ChatMessageRepository;
use App\Repository\ProposalRepository;
use App\Rule\RuleCode;
use App\Rule\RuleViolation;
use BcMath\Number;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * The engineer adds what the model missed, or works without the model.
 * The proposal still has to be confirmed, like any other.
 */
final readonly class AddProposal
{
    public function __construct(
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
        if ($qty <= 0) {
            throw new RuleViolation(RuleCode::InvalidQuantity, 'Кількість має бути більшою за нуль.');
        }
        if (null === $estimateLineId && '' === trim($description ?? '')) {
            throw new RuleViolation(RuleCode::Incomplete, 'Вкажіть рядок кошторису або опис додаткової роботи.');
        }

        $message = $this->messages->get($chatMessageId);
        $proposal = new Proposal(
            $message,
            extractionRun: null,
            kind: null !== $estimateLineId ? ProposalKind::Work : ProposalKind::Extra,
            createdAt: $this->clock->now(),
            estimateLine: null !== $estimateLineId ? $message->estimate->line($estimateLineId) : null,
            qty: $qty,
            unit: $unit,
            description: $description,
        );
        $this->proposals->add($proposal);
        $this->entityManager->flush();

        return (int) $proposal->id;
    }
}
