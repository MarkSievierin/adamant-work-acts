<?php

declare(strict_types=1);

namespace App\Application\Extraction;

use App\Repository\ExtractionRunRepository;
use App\Rule\RuleCode;
use App\Rule\RuleViolation;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DatabaseException;

/**
 * The engineer starts the extraction and gets a finished run.
 *
 * The lock belongs to the connection and disappears together with a request that died. So the one who
 * holds it knows that nobody works on a run that is still active in the database.
 */
final readonly class RunExtraction
{
    /** Any constant number: it names the lock in the database. */
    public const int LOCK = 20261214;

    public function __construct(
        private Connection $connection,
        private ExtractionRunRepository $runs,
        private FailInterruptedRuns $failInterruptedRuns,
        private CreateExtractionRun $createExtractionRun,
        private ExtractProposals $extractProposals,
    ) {
    }

    /**
     * @return ExtractionResult|null null when there is nothing to extract
     */
    public function __invoke(int $estimateId): ?ExtractionResult
    {
        if (!$this->lock()) {
            throw new RuleViolation(RuleCode::ExtractionActive, 'Розбір уже триває. Дочекайтеся його завершення.');
        }

        try {
            ($this->failInterruptedRuns)();
            // A request can die before its run is started. Such a run has cost nothing, so it is simply done now.
            $run = $this->runs->nextQueuedId() ?? ($this->createExtractionRun)($estimateId);

            return null === $run ? null : ($this->extractProposals)($run);
        } catch (\Throwable $error) {
            try {
                ($this->failInterruptedRuns)();
            } catch (DatabaseException) {
                // Without the database the run stays running, and the next start closes it. The first error matters more.
            }

            throw $error;
        } finally {
            $this->unlock();
        }
    }

    /**
     * @return list<int> the ids of the runs that nobody works on any more
     */
    public function closeInterrupted(): array
    {
        if (!$this->lock()) {
            return [];
        }

        try {
            return ($this->failInterruptedRuns)();
        } finally {
            $this->unlock();
        }
    }

    private function lock(): bool
    {
        return true === $this->connection->fetchOne('SELECT pg_try_advisory_lock(?)', [self::LOCK]);
    }

    private function unlock(): void
    {
        $this->connection->executeQuery('SELECT pg_advisory_unlock(?)', [self::LOCK]);
    }
}
