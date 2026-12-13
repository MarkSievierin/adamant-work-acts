<?php

declare(strict_types=1);

namespace App\Tests;

use Doctrine\DBAL\Connection;

/**
 * An estimate with one line and 20 m confirmed on it.
 *
 * Locks are visible only between connections, so these rows are committed. The test must call delete().
 */
final readonly class CommittedEstimate
{
    private const string NOW = '2026-12-07T18:00:00+02:00';

    public int $estimateId;
    public int $lineId;
    public int $messageId;
    public int $proposalId;
    public int $workId;

    public function __construct(private Connection $connection)
    {
        $this->estimateId = $this->insert('estimate', ['object_name' => 'Lock test', 'currency' => 'UAH', 'vat_rate' => '0.20']);
        $this->lineId = $this->insert('estimate_line', ['estimate_id' => $this->estimateId, 'line_no' => 1, 'name' => 'Cable', 'unit' => 'м', 'qty' => '160', 'price' => '1']);
        $import = $this->insert('chat_import', ['estimate_id' => $this->estimateId, 'filename' => 'chat.json', 'created_at' => self::NOW]);
        $this->messageId = $this->insert('chat_message', [
            'estimate_id' => $this->estimateId, 'chat_import_id' => $import, 'chat' => 'Lock test', 'external_id' => 'm01',
            'author' => 'petro', 'sent_at' => self::NOW, 'attachments' => '[]', 'extraction_status' => 'done', 'processed_by' => 'model',
        ]);
        $this->proposalId = $this->insert('proposal', [
            'chat_message_id' => $this->messageId, 'kind' => 'work', 'estimate_line_id' => $this->lineId, 'qty' => '20',
            'approximate' => 'false', 'status' => 'confirmed', 'created_at' => self::NOW, 'decided_at' => self::NOW,
        ]);
        $this->workId = $this->insert('confirmed_work', [
            'proposal_id' => $this->proposalId, 'estimate_line_id' => $this->lineId, 'qty' => '20', 'confirmed_at' => self::NOW,
        ]);
    }

    /**
     * @return int the id of an act that holds all 20 m
     */
    public function addSentAct(): int
    {
        $act = $this->insert('act', [
            'estimate_id' => $this->estimateId, 'number' => 1, 'date_from' => '2026-11-30', 'date_to' => '2026-12-07', 'status' => 'sent',
            'vat_rate' => '0.20', 'total_without_vat' => '20', 'vat' => '4', 'total_with_vat' => '24', 'created_at' => self::NOW, 'sent_at' => self::NOW,
        ]);
        $this->insert('act_line', [
            'act_id' => $act, 'estimate_line_id' => $this->lineId, 'line_no' => 1, 'name' => 'Cable', 'unit' => 'м', 'qty' => '20', 'price' => '1', 'amount' => '20',
        ]);

        return $act;
    }

    /**
     * @return int the id of a message that is not processed yet
     */
    public function addPendingMessage(): int
    {
        return $this->insert('chat_message', [
            'estimate_id' => $this->estimateId,
            'chat_import_id' => (int) $this->connection->fetchOne('SELECT id FROM chat_import WHERE estimate_id = ?', [$this->estimateId]),
            'chat' => 'Lock test', 'external_id' => 'm02', 'author' => 'petro', 'sent_at' => self::NOW, 'attachments' => '[]', 'extraction_status' => 'pending',
        ]);
    }

    public function addQueuedRun(): void
    {
        $this->insert('extraction_run', ['estimate_id' => $this->estimateId, 'status' => 'queued', 'created_at' => self::NOW]);
    }

    /**
     * Also deletes what the tested operations have added.
     */
    public function delete(): void
    {
        $this->connection->executeStatement('DELETE FROM act_line WHERE estimate_line_id = ?', [$this->lineId]);
        $this->connection->executeStatement('DELETE FROM confirmed_work WHERE estimate_line_id = ?', [$this->lineId]);
        foreach (['proposal', 'extraction_run_message'] as $table) {
            $this->connection->executeStatement(\sprintf('DELETE FROM %s WHERE chat_message_id IN (SELECT id FROM chat_message WHERE estimate_id = ?)', $table), [$this->estimateId]);
        }
        foreach (['extraction_run', 'act', 'chat_message', 'chat_import', 'estimate_line'] as $table) {
            $this->connection->executeStatement(\sprintf('DELETE FROM %s WHERE estimate_id = ?', $table), [$this->estimateId]);
        }
        $this->connection->executeStatement('DELETE FROM estimate WHERE id = ?', [$this->estimateId]);
    }

    /**
     * @param array<string, scalar> $row
     */
    private function insert(string $table, array $row): int
    {
        $this->connection->insert($table, $row);

        return (int) $this->connection->lastInsertId();
    }
}
