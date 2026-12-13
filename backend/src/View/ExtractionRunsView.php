<?php

declare(strict_types=1);

namespace App\View;

use App\Repository\ChatMessageRepository;
use App\Rule\RuleCode;
use App\Rule\RuleViolation;
use Doctrine\DBAL\Connection;

/**
 * The raw answer of the model is not shown: it is for the developer.
 */
final readonly class ExtractionRunsView
{
    private const int LATEST = 50;

    private const string RUNS = <<<'SQL'
        SELECT run.id, run.status, run.model, run.created_at, run.started_at, run.finished_at, run.error,
            count(*) FILTER (WHERE sent.outcome = 'saved') AS saved,
            count(*) FILTER (WHERE sent.outcome = 'failed') AS failed,
            count(*) FILTER (WHERE sent.outcome = 'skipped') AS skipped
        FROM extraction_run run
        LEFT JOIN extraction_run_message sent ON sent.extraction_run_id = run.id
        SQL;

    public function __construct(private Connection $connection, private ChatMessageRepository $messages)
    {
    }

    /**
     * @return array{not_processed: int, runs: list<array<string, mixed>>} the newest first
     */
    public function list(int $estimateId): array
    {
        $runs = $this->connection->fetchAllAssociative(
            self::RUNS.' WHERE run.id IN (SELECT id FROM extraction_run WHERE estimate_id = ? ORDER BY id DESC LIMIT '.self::LATEST.') GROUP BY run.id ORDER BY run.id DESC',
            [$estimateId],
        );

        return [
            'not_processed' => $this->messages->countToExtract($estimateId),
            'runs' => array_map(self::run(...), $runs),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function show(int $id): array
    {
        $run = $this->connection->fetchAssociative(self::RUNS.' WHERE run.id = ? GROUP BY run.id', [$id]);
        if (false === $run) {
            throw new RuleViolation(RuleCode::NotFound, 'Розбір не знайдено.');
        }

        return [...self::run($run), 'messages' => $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT message.id, message.chat, message.external_id, sent.outcome, sent.error
                FROM extraction_run_message sent
                JOIN chat_message message ON message.id = sent.chat_message_id
                WHERE sent.extraction_run_id = ?
                ORDER BY message.sent_at, message.id
                SQL,
            [$id],
        )];
    }

    /**
     * @param array<string, mixed> $run
     *
     * @return array<string, mixed>
     */
    private static function run(array $run): array
    {
        return [
            ...$run,
            'created_at' => Format::time($run['created_at']),
            'started_at' => Format::time($run['started_at']),
            'finished_at' => Format::time($run['finished_at']),
        ];
    }
}
