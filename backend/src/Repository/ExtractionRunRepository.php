<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ExtractionRun;
use App\Entity\ExtractionRunMessage;
use Doctrine\ORM\EntityManagerInterface;

final readonly class ExtractionRunRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function add(ExtractionRun $run): void
    {
        $this->entityManager->persist($run);
    }

    public function addMessage(ExtractionRunMessage $message): void
    {
        $this->entityManager->persist($message);
    }
}
