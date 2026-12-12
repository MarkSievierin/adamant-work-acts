<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Proposal;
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

    public function add(Proposal $proposal): void
    {
        $this->entityManager->persist($proposal);
    }

    private static function notFound(): RuleViolation
    {
        return new RuleViolation(RuleCode::NotFound, 'Пропозицію не знайдено.');
    }
}
