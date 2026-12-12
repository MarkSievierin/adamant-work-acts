<?php

declare(strict_types=1);

namespace App\Application;

use App\Entity\Estimate;
use App\Rule\RuleCode;
use App\Rule\RuleViolation;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Every operation that changes volume or acts runs here, one at a time for an estimate.
 */
final class EstimateTransaction
{
    private bool $running = false;

    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /**
     * @template T
     *
     * @param \Closure(Estimate): T $operation
     *
     * @return T
     */
    public function run(int $estimateId, \Closure $operation): mixed
    {
        if ($this->running) {
            throw new \LogicException('Operations on an estimate cannot be nested: the inner one would drop the changes of the outer one.');
        }

        $this->running = true;
        try {
            return $this->entityManager->getConnection()->transactional(function () use ($estimateId, $operation) {
                // Entities read before the lock may be stale, and Doctrine would not read them again.
                $this->entityManager->clear();
                $estimate = $this->entityManager->find(Estimate::class, $estimateId, LockMode::PESSIMISTIC_WRITE)
                    ?? throw new RuleViolation(RuleCode::NotFound, 'Кошторис не знайдено.');

                $result = $operation($estimate);
                $this->entityManager->flush();

                return $result;
            });
        } catch (\Throwable $error) {
            // The database is rolled back, but the entities still hold the refused changes: the next flush would save them.
            $this->entityManager->clear();

            throw $error;
        } finally {
            $this->running = false;
        }
    }
}
