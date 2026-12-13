<?php

declare(strict_types=1);

namespace App\Tests\Application\Extraction;

use App\Application\Extraction\ExtractionResult;
use App\Application\Extraction\ExtractProposals;
use App\Application\Extraction\QueueExtraction;
use App\Extraction\LanguageModel;
use App\Tests\Application\Volume\VolumeTestCase;
use App\Tests\Extraction\FakeModel;

abstract class ExtractionTestCase extends VolumeTestCase
{
    protected const string CHAT = 'Вигадана 7 — монтаж';

    protected FakeModel $model;

    protected function setUp(): void
    {
        parent::setUp();

        $this->model = new FakeModel();
        self::getContainer()->set(LanguageModel::class, $this->model);
    }

    protected function extract(): ExtractionResult
    {
        $run = $this->service(QueueExtraction::class)($this->estimateId());
        self::assertNotNull($run, 'There is nothing to extract.');

        return $this->service(ExtractProposals::class)($run);
    }

    /**
     * Messages get their sending time from the number: m05 is sent after m03.
     */
    protected function pending(string $externalId, string $chat = self::CHAT, string $text = 'Текст', string $status = 'pending'): int
    {
        $sentAt = new \DateTimeImmutable('2026-12-01T08:00:00+02:00')->modify('+'.(int) substr($externalId, 1).' minutes');
        $this->connection->insert('chat_message', [
            'estimate_id' => $this->estimateId(),
            'chat_import_id' => $this->connection->fetchOne('SELECT max(id) FROM chat_import'),
            'chat' => $chat, 'external_id' => $externalId, 'author' => 'petro', 'sent_at' => $sentAt->format(\DATE_ATOM),
            'text' => $text, 'attachments' => '[]', 'extraction_status' => $status,
        ]);

        return (int) $this->connection->lastInsertId();
    }

    /**
     * @param array<int, list<array<string, mixed>>> $proposals by the id of the message
     */
    protected static function answer(array $proposals): string
    {
        $results = [];
        foreach ($proposals as $message => $items) {
            $results[] = ['message' => $message, 'proposals' => $items];
        }

        return json_encode(['messages' => $results], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE);
    }

    /**
     * @return array<string, mixed>
     */
    protected static function work(int $line, int|string $qty): array
    {
        return ['kind' => 'work', 'line' => $line, 'qty' => $qty];
    }

    /**
     * @return array<string, mixed>
     */
    protected static function correction(string $related, int|string $qty): array
    {
        return ['kind' => 'correction', 'related' => $related, 'qty' => $qty];
    }

    /**
     * Saves one message through the model and returns the ids of its proposals.
     *
     * @param array<string, mixed> ...$proposals
     *
     * @return non-empty-list<int>
     */
    protected function extracted(string $externalId, array ...$proposals): array
    {
        $message = $this->pending($externalId);
        $this->model->willAnswer(self::answer([$message => array_values($proposals)]));
        $result = $this->extract();
        self::assertSame(1, $result->saved, $result->failures[0]->reason ?? '');

        $ids = $this->proposalIds($message);
        self::assertNotEmpty($ids);

        return $ids;
    }

    /**
     * @return list<int>
     */
    protected function proposalIds(int $message): array
    {
        return array_map(intval(...), $this->connection->fetchFirstColumn('SELECT id FROM proposal WHERE chat_message_id = ? ORDER BY id', [$message]));
    }

    protected function related(int $proposal): ?int
    {
        $id = $this->connection->fetchOne('SELECT related_proposal_id FROM proposal WHERE id = ?', [$proposal]);

        return null === $id ? null : (int) $id;
    }

    protected function assertMessage(int $message, string $status, ?string $source, int $proposals): void
    {
        self::assertSame(
            ['extraction_status' => $status, 'processed_by' => $source, 'proposals' => $proposals],
            $this->connection->fetchAssociative(
                'SELECT extraction_status, processed_by, (SELECT count(*) FROM proposal WHERE chat_message_id = message.id) AS proposals FROM chat_message message WHERE id = ?',
                [$message],
            ),
        );
    }

    /**
     * @param array<int, string> $expected outcomes by the id of the message
     */
    protected function assertRun(int $run, string $status, array $expected): void
    {
        self::assertSame($status, $this->connection->fetchOne('SELECT status FROM extraction_run WHERE id = ?', [$run]));
        self::assertEquals($expected, $this->connection->fetchAllKeyValue('SELECT chat_message_id, outcome FROM extraction_run_message WHERE extraction_run_id = ?', [$run]));
    }
}
