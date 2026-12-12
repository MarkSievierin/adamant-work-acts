<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Estimate;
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

    public function add(Estimate $estimate): void
    {
        $this->entityManager->persist($estimate);
    }
}
