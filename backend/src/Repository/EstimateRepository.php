<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Estimate;
use App\Rule\RuleCode;
use App\Rule\RuleViolation;
use Doctrine\ORM\EntityManagerInterface;

final readonly class EstimateRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function existsForObject(string $objectName): bool
    {
        return null !== $this->entityManager->getRepository(Estimate::class)->findOneBy(['objectName' => $objectName]);
    }

    /**
     * Does not load the line: it has to be read after the estimate is locked.
     */
    public function idOfLine(int $estimateLineId): int
    {
        $id = $this->entityManager->getConnection()->fetchOne('SELECT estimate_id FROM estimate_line WHERE id = ?', [$estimateLineId]);

        return \is_int($id) ? $id : throw new RuleViolation(RuleCode::NotFound, 'Рядок кошторису не знайдено.');
    }

    public function add(Estimate $estimate): void
    {
        $this->entityManager->persist($estimate);
    }
}
