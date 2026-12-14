<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ChatMessage;
use App\Entity\ConfirmedWork;
use App\Entity\EstimateLine;
use App\Entity\Proposal;
use App\Enum\ProposalKind;
use App\Rule\RuleCode;
use App\Rule\RuleViolation;
use Doctrine\ORM\EntityManagerInterface;

final readonly class ConfirmedWorkRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function get(int $id): ConfirmedWork
    {
        return $this->entityManager->find(ConfirmedWork::class, $id) ?? throw self::notFound();
    }

    public function activeOf(Proposal $proposal): ?ConfirmedWork
    {
        return $this->entityManager->getRepository(ConfirmedWork::class)->findOneBy(['proposal' => $proposal, 'revokedAt' => null]);
    }

    /**
     * Does not load the row: it has to be read after the estimate is locked.
     */
    public function estimateIdOf(int $id): int
    {
        $estimateId = $this->entityManager->getConnection()->fetchOne(
            'SELECT line.estimate_id FROM confirmed_work work JOIN estimate_line line ON line.id = work.estimate_line_id WHERE work.id = ?',
            [$id],
        );

        return \is_int($estimateId) ? $estimateId : throw self::notFound();
    }

    /**
     * The volume of the proposal or of any correction of it. The group has at most one.
     */
    public function activeInGroupOf(Proposal $original): ?ConfirmedWork
    {
        /* @var ConfirmedWork|null */
        return $this->entityManager->createQuery(
            'SELECT work FROM App\Entity\ConfirmedWork work JOIN work.proposal proposal
            WHERE work.revokedAt IS NULL AND (proposal = :original OR (proposal.relatedProposal = :original AND proposal.kind = :correction))',
        )
            ->setParameter('original', $original)
            ->setParameter('correction', ProposalKind::Correction)
            ->getOneOrNullResult();
    }

    /**
     * The volume reported by the message. A correction belongs to two messages: its own one and the corrected one.
     *
     * @return list<ConfirmedWork>
     */
    public function activeOfMessage(ChatMessage $message): array
    {
        /* @var list<ConfirmedWork> */
        return $this->entityManager->createQuery(
            'SELECT work FROM App\Entity\ConfirmedWork work
            JOIN work.estimateLine line JOIN work.proposal proposal LEFT JOIN proposal.relatedProposal original
            WHERE work.revokedAt IS NULL
            AND (proposal.chatMessage = :message OR (proposal.kind = :correction AND original.chatMessage = :message))
            ORDER BY line.lineNo, work.id',
        )
            ->setParameter('message', $message)
            ->setParameter('correction', ProposalKind::Correction)
            ->getResult();
    }

    /**
     * @return list<ConfirmedWork> in the order of the chat
     */
    public function activeOnLine(EstimateLine $line): array
    {
        /* @var list<ConfirmedWork> */
        return $this->entityManager->createQuery(
            'SELECT work, proposal, message FROM App\Entity\ConfirmedWork work JOIN work.proposal proposal JOIN proposal.chatMessage message
            WHERE work.revokedAt IS NULL AND work.estimateLine = :line
            ORDER BY message.sentAt, message.id, work.id',
        )
            ->setParameter('line', $line)
            ->getResult();
    }

    /**
     * The first flush saves a revocation: Doctrine runs inserts before updates, and the unique index
     * on active rows would reject the new row. The second one lets the next sums see the new row.
     */
    public function add(ConfirmedWork $work): void
    {
        $this->entityManager->flush();
        $this->entityManager->persist($work);
        $this->entityManager->flush();
    }

    private static function notFound(): RuleViolation
    {
        return new RuleViolation(RuleCode::NotFound, 'Підтверджений обсяг не знайдено.');
    }
}
