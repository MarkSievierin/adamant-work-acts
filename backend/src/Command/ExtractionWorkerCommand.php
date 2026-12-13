<?php

declare(strict_types=1);

namespace App\Command;

use App\Application\Extraction\ExtractionResult;
use App\Application\Extraction\ExtractProposals;
use App\Application\Extraction\FailInterruptedRuns;
use App\Repository\ExtractionRunRepository;
use Doctrine\DBAL\Connection;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * An unexpected error stops the worker on purpose. Docker starts it again, and then the run is marked as failed.
 */
#[AsCommand('app:extraction-worker', 'Works on the queued extraction runs. One worker at a time, a second one waits.')]
final readonly class ExtractionWorkerCommand
{
    /** Any constant number: it names the lock of the worker in the database. */
    public const int LOCK = 20261214;
    private const int PAUSE_SECONDS = 1;

    public function __construct(
        private Connection $connection,
        private ExtractionRunRepository $runs,
        private ExtractProposals $extractProposals,
        private FailInterruptedRuns $failInterruptedRuns,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Option('Work on one run, if there is any, and stop')] bool $once = false): int
    {
        // Belongs to the connection, so it disappears together with the worker.
        $this->connection->executeQuery('SELECT pg_advisory_lock(?)', [self::LOCK]);
        foreach (($this->failInterruptedRuns)() as $id) {
            $io->writeln(\sprintf('Run %d was interrupted and is marked as failed.', $id));
        }
        $io->writeln('The worker is ready.');

        do {
            $id = $this->runs->nextQueuedId();
            if (null !== $id) {
                self::report($io, ($this->extractProposals)($id));
            } elseif (!$once) {
                $this->clock->sleep(self::PAUSE_SECONDS);
            }
        } while (!$once);

        $this->connection->executeQuery('SELECT pg_advisory_unlock(?)', [self::LOCK]);

        return Command::SUCCESS;
    }

    private static function report(SymfonyStyle $io, ExtractionResult $result): void
    {
        $io->writeln(\sprintf(
            'Run %d: %s. Messages saved: %d, failed: %d, processed meanwhile: %d, left for the next run: %d.',
            $result->runId,
            $result->status->value,
            $result->saved,
            \count($result->failures),
            $result->skipped,
            $result->notSent,
        ));
        if (null !== $result->error) {
            $io->warning($result->error);
        }
        // Without an answer all messages have the same reason.
        $messages = [];
        foreach ($result->failures as $failure) {
            $messages[$failure->reason][] = \sprintf('%s (%s)', $failure->externalId, $failure->chat);
        }
        foreach ($messages as $reason => $names) {
            $io->writeln(OutputFormatter::escape(\sprintf('%s: %s', implode(', ', $names), $reason)));
        }
    }
}
