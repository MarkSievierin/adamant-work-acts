<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ExtraWork;
use App\Entity\Proposal;
use App\Rule\RuleCode;
use App\Rule\RuleViolation;
use Doctrine\ORM\EntityManagerInterface;

final readonly class ExtraWorkRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function get(int $id): ExtraWork
    {
        return $this->entityManager->find(ExtraWork::class, $id)
            ?? throw new RuleViolation(RuleCode::NotFound, 'Додаткову роботу не знайдено.');
    }

    public function existsFor(Proposal $proposal): bool
    {
        return null !== $this->entityManager->getRepository(ExtraWork::class)->findOneBy(['proposal' => $proposal]);
    }

    public function add(ExtraWork $extraWork): void
    {
        $this->entityManager->persist($extraWork);
    }
}
