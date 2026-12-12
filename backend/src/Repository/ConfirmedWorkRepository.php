<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ConfirmedWork;
use App\Entity\Proposal;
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
     * Flushes what was revoked before: Doctrine runs inserts before updates,
     * and the unique index on active rows would reject the new row.
     */
    public function add(ConfirmedWork $work): void
    {
        $this->entityManager->flush();
        $this->entityManager->persist($work);
    }

    private static function notFound(): RuleViolation
    {
        return new RuleViolation(RuleCode::NotFound, 'Підтверджений обсяг не знайдено.');
    }
}
