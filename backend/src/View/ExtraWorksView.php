<?php

declare(strict_types=1);

namespace App\View;

use Doctrine\DBAL\Connection;

final readonly class ExtraWorksView
{
    public function __construct(private Connection $connection)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(int $estimateId): array
    {
        $works = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT work.id, work.proposal_id, message.id AS message_id, message.external_id, work.description, work.unit, work.qty, work.note, work.created_at
                FROM extra_work work
                JOIN proposal ON proposal.id = work.proposal_id
                JOIN chat_message message ON message.id = proposal.chat_message_id
                WHERE message.estimate_id = ?
                ORDER BY work.id
                SQL,
            [$estimateId],
        );

        return array_map(
            static fn (array $work) => [...$work, 'qty' => Format::quantity($work['qty']), 'created_at' => Format::time($work['created_at'])],
            $works,
        );
    }
}
