<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ChatMessage;
use App\Entity\Proposal;
use App\Enum\ProposalKind;
use App\Enum\ProposalStatus;
use App\Rule\RuleCode;
use App\Rule\RuleViolation;
use Doctrine\ORM\EntityManagerInterface;

final readonly class ProposalRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function get(int $id): Proposal
    {
        return $this->entityManager->find(Proposal::class, $id) ?? throw self::notFound();
    }

    /**
     * Does not load the proposal: it has to be read after the estimate is locked.
     */
    public function estimateIdOf(int $id): int
    {
        $estimateId = $this->entityManager->getConnection()->fetchOne(
            'SELECT message.estimate_id FROM proposal JOIN chat_message message ON message.id = proposal.chat_message_id WHERE proposal.id = ?',
            [$id],
        );

        return \is_int($estimateId) ? $estimateId : throw self::notFound();
    }

    /**
     * @param list<ChatMessage> $messages
     *
     * @return list<Proposal>
     */
    public function ofMessages(array $messages): array
    {
        return $this->entityManager->getRepository(Proposal::class)->findBy(['chatMessage' => $messages], ['id' => 'ASC']);
    }

    /**
     * The original and all its corrections, except the given proposal. An accepted extra work is not volume.
     */
    public function hasOtherConfirmedInGroup(Proposal $proposal): bool
    {
        return 0 < (int) $this->entityManager->createQuery(
            'SELECT COUNT(other.id) FROM App\Entity\Proposal other
            WHERE other <> :proposal AND other.status = :confirmed
            AND (other = :root OR (other.relatedProposal = :root AND other.kind = :correction))
            AND NOT EXISTS (SELECT extra.id FROM App\Entity\ExtraWork extra WHERE extra.proposal = other)',
        )
            ->setParameter('proposal', $proposal)
            ->setParameter('root', $proposal->groupRoot())
            ->setParameter('confirmed', ProposalStatus::Confirmed)
            ->setParameter('correction', ProposalKind::Correction)
            ->getSingleScalarResult();
    }

    /**
     * Duplicates of the proposal, of its corrections, of their corrections and so on:
     * the model may name any of them, and it is still the same work.
     *
     * @return list<Proposal>
     */
    public function duplicatesOfGroup(Proposal $root): array
    {
        // A reference always goes to an earlier proposal, so there are no cycles.
        $ids = $this->entityManager->getConnection()->fetchFirstColumn(
            <<<'SQL'
                WITH RECURSIVE chain AS (
                    SELECT id, kind FROM proposal WHERE related_proposal_id = :root
                    UNION
                    SELECT next.id, next.kind FROM proposal next JOIN chain ON next.related_proposal_id = chain.id
                )
                SELECT id FROM chain WHERE kind = :duplicate
                SQL,
            ['root' => $root->id, 'duplicate' => ProposalKind::Duplicate->value],
        );

        return $this->entityManager->getRepository(Proposal::class)->findBy(['id' => $ids], ['id' => 'ASC']);
    }

    public function add(Proposal $proposal): void
    {
        $this->entityManager->persist($proposal);
    }

    private static function notFound(): RuleViolation
    {
        return new RuleViolation(RuleCode::NotFound, 'Пропозицію не знайдено.');
    }
}
