<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Estimate;
use App\Entity\ExtractionRun;
use App\Entity\ExtractionRunMessage;
use App\Enum\ExtractionRunStatus;
use App\Rule\RuleCode;
use App\Rule\RuleViolation;
use Doctrine\ORM\EntityManagerInterface;

final readonly class ExtractionRunRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function get(int $id): ExtractionRun
    {
        return $this->entityManager->find(ExtractionRun::class, $id) ?? throw self::notFound();
    }

    /**
     * Does not load the run: it has to be read after the estimate is locked.
     */
    public function estimateIdOf(int $id): int
    {
        $estimateId = $this->entityManager->getConnection()->fetchOne('SELECT estimate_id FROM extraction_run WHERE id = ?', [$id]);

        return \is_int($estimateId) ? $estimateId : throw self::notFound();
    }

    public function hasActive(Estimate $estimate): bool
    {
        return null !== $this->entityManager->getRepository(ExtractionRun::class)->findOneBy(['estimate' => $estimate, 'finishedAt' => null]);
    }

    public function nextQueuedId(): ?int
    {
        return $this->idsWith(ExtractionRunStatus::Queued)[0] ?? null;
    }

    /**
     * @return list<int>
     */
    public function runningIds(): array
    {
        return $this->idsWith(ExtractionRunStatus::Running);
    }

    public function add(ExtractionRun $run): void
    {
        $this->entityManager->persist($run);
    }

    public function addMessage(ExtractionRunMessage $message): void
    {
        $this->entityManager->persist($message);
    }

    /**
     * @return list<int> the oldest first
     */
    private function idsWith(ExtractionRunStatus $status): array
    {
        return array_map(intval(...), $this->entityManager->getConnection()->fetchFirstColumn('SELECT id FROM extraction_run WHERE status = ? ORDER BY id', [$status->value]));
    }

    private static function notFound(): RuleViolation
    {
        return new RuleViolation(RuleCode::NotFound, 'Розбір не знайдено.');
    }
}
