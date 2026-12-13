<?php

declare(strict_types=1);

namespace App\View;

use App\Enum\MessageProcessor;
use App\Enum\ProposalKind;
use App\Enum\ProposalStatus;
use App\Volume\LineToConfirm;
use Doctrine\DBAL\Connection;

/**
 * The messages with their proposals. The number of queries does not depend on the number of messages.
 */
final readonly class MessagesView
{
    public function __construct(private Connection $connection)
    {
    }

    /**
     * @return list<array<string, mixed>> the oldest first
     */
    public function list(int $estimateId): array
    {
        $messages = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT message.id, message.chat, message.external_id, message.author, member.name AS author_name, member.role AS author_role,
                    message.sent_at, message.text, message.attachments, message.forwarded_from,
                    message.forward_of_message_id, original.external_id AS forward_of_external_id,
                    message.extraction_status, message.processed_by, failure.error
                FROM chat_message message
                LEFT JOIN chat_member member ON member.code = message.author
                LEFT JOIN chat_message original ON original.id = message.forward_of_message_id
                LEFT JOIN (
                    SELECT DISTINCT ON (chat_message_id) chat_message_id, error
                    FROM extraction_run_message
                    WHERE outcome = 'failed'
                    ORDER BY chat_message_id, extraction_run_id DESC
                ) failure ON failure.chat_message_id = message.id AND message.extraction_status = 'failed'
                WHERE message.estimate_id = ?
                ORDER BY message.sent_at, message.id
                SQL,
            [$estimateId],
        );
        $proposals = $this->proposals($estimateId);

        return array_map(static fn (array $message) => [
            'id' => $message['id'],
            'chat' => $message['chat'],
            'external_id' => $message['external_id'],
            'author' => $message['author'],
            'author_name' => $message['author_name'],
            'author_role' => $message['author_role'],
            'sent_at' => Format::time($message['sent_at']),
            'text' => $message['text'],
            'attachments' => json_decode($message['attachments'], true, flags: \JSON_THROW_ON_ERROR),
            'forwarded_from' => null === $message['forwarded_from'] ? null : Format::source(json_decode($message['forwarded_from'], true, flags: \JSON_THROW_ON_ERROR)),
            'forward_of' => null === $message['forward_of_message_id'] ? null : ['id' => $message['forward_of_message_id'], 'external_id' => $message['forward_of_external_id']],
            'status' => $message['extraction_status'],
            'processed_by' => $message['processed_by'],
            'error' => $message['error'],
            'proposals' => $proposals[$message['id']] ?? [],
        ], $messages);
    }

    /**
     * @return array<int, list<array<string, mixed>>> by the id of the message
     */
    private function proposals(int $estimateId): array
    {
        $units = $this->connection->fetchAllKeyValue('SELECT id, unit FROM estimate_line WHERE estimate_id = ?', [$estimateId]);
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT proposal.*, original.estimate_line_id AS original_line_id, original.chat_message_id AS original_message_id,
                    original_message.external_id AS original_external_id, extra.id AS extra_work_id,
                    work.id AS work_id, work.estimate_line_id AS work_line_id, work.qty AS work_qty, work.over_estimate_qty
                FROM proposal
                JOIN chat_message message ON message.id = proposal.chat_message_id
                LEFT JOIN proposal original ON original.id = proposal.related_proposal_id
                LEFT JOIN chat_message original_message ON original_message.id = original.chat_message_id
                LEFT JOIN confirmed_work work ON work.proposal_id = proposal.id AND work.revoked_at IS NULL
                LEFT JOIN extra_work extra ON extra.proposal_id = proposal.id
                WHERE message.estimate_id = ?
                ORDER BY proposal.id
                SQL,
            [$estimateId],
        );

        // A work and its corrections have one volume, so it is found by the work that they correct.
        $countedLines = [];
        foreach ($rows as $row) {
            if (null !== $row['work_id']) {
                $countedLines[self::correctedId($row) ?? $row['id']] = $row['work_line_id'];
            }
        }

        $proposals = [];
        foreach ($rows as $row) {
            $line = self::lineToConfirm($row, $countedLines);
            $unitLine = $row['work_line_id'] ?? $line;
            $proposals[$row['chat_message_id']][] = self::proposal($row, $line, null === $unitLine ? null : $units[$unitLine]);
        }

        return $proposals;
    }

    /**
     * @param array<string, mixed> $row
     * @param array<int, int>      $countedLines by the id of the corrected work
     */
    private static function lineToConfirm(array $row, array $countedLines): ?int
    {
        /** @var int|null $proposed */
        $proposed = $row['estimate_line_id'];
        $corrected = self::correctedId($row);
        if (null === $corrected) {
            return $proposed;
        }
        /** @var int|null $original */
        $original = $row['original_line_id'];

        return LineToConfirm::choose($proposed, $original, $countedLines[$corrected] ?? null);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function correctedId(array $row): ?int
    {
        return ProposalKind::Correction->value === $row['kind'] ? $row['related_proposal_id'] : null;
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    private static function proposal(array $row, ?int $lineToConfirm, ?string $unitOfLine): array
    {
        return [
            'id' => $row['id'],
            'kind' => $row['kind'],
            'status' => $row['status'],
            'source' => self::source($row),
            'line_id' => $row['estimate_line_id'],
            'qty' => Format::quantity($row['qty']),
            'unit' => $row['unit'],
            'approximate' => $row['approximate'],
            'description' => $row['description'],
            'reason' => $row['reason'],
            'decided_at' => Format::time($row['decided_at']),
            'related' => null === $row['related_proposal_id'] ? null : [
                'id' => $row['related_proposal_id'],
                'message_id' => $row['original_message_id'],
                'external_id' => $row['original_external_id'],
            ],
            // The line that is used when the engineer only presses "confirm".
            'confirm_line_id' => ProposalStatus::Pending->value === $row['status'] ? $lineToConfirm : null,
            // The quantity is counted in the unit of the line, whatever the proposal says.
            'unit_differs' => null !== $row['unit'] && null !== $unitOfLine && $row['unit'] !== $unitOfLine,
            'volume' => null === $row['work_id'] ? null : [
                'confirmed_work_id' => $row['work_id'],
                'line_id' => $row['work_line_id'],
                'qty' => Format::quantity($row['work_qty']),
                'over_estimate_qty' => Format::quantity($row['over_estimate_qty']),
            ],
            'extra_work_id' => $row['extra_work_id'],
        ];
    }

    /**
     * Without the model, the import only asks about forwards, and the engineer never adds questions.
     *
     * @param array<string, mixed> $row
     */
    private static function source(array $row): string
    {
        return match (true) {
            null !== $row['extraction_run_id'] => MessageProcessor::Model->value,
            ProposalKind::Question->value === $row['kind'] => MessageProcessor::Import->value,
            default => MessageProcessor::Engineer->value,
        };
    }
}
