<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Estimate;
use App\Entity\EstimateLine;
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

    /**
     * @return list<EstimateLine>
     */
    public function linesOf(int $estimateId): array
    {
        return $this->entityManager->getRepository(EstimateLine::class)->findBy(['estimate' => $estimateId], ['lineNo' => 'ASC']);
    }

    /**
     * The MVP works with one object.
     */
    public function onlyId(): int
    {
        $ids = $this->entityManager->getConnection()->fetchFirstColumn('SELECT id FROM estimate LIMIT 2');

        return 1 === \count($ids) && \is_int($ids[0]) ? $ids[0] : throw new RuleViolation(RuleCode::NotFound, 'У системі має бути один кошторис.');
    }

    public function add(Estimate $estimate): void
    {
        $this->entityManager->persist($estimate);
    }
}
