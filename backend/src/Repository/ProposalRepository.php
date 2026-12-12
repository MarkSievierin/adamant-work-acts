<?php

declare(strict_types=1);

namespace App\Repository;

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
     * Duplicates of the proposal or of any correction of it.
     *
     * @return list<Proposal>
     */
    public function duplicatesOfGroup(Proposal $root): array
    {
        /* @var list<Proposal> */
        return $this->entityManager->createQuery(
            'SELECT duplicate FROM App\Entity\Proposal duplicate JOIN duplicate.relatedProposal original
            WHERE duplicate.kind = :duplicate
            AND (original = :root OR (original.relatedProposal = :root AND original.kind = :correction))
            ORDER BY duplicate.id',
        )
            ->setParameter('duplicate', ProposalKind::Duplicate)
            ->setParameter('root', $root)
            ->setParameter('correction', ProposalKind::Correction)
            ->getResult();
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
