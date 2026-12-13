<?php

declare(strict_types=1);

namespace App\View;

use App\Enum\ActStatus;
use App\Rule\RuleCode;
use App\Rule\RuleViolation;
use Doctrine\DBAL\Connection;

final readonly class ActsView
{
    private const string COLUMNS = 'id, number, date_from, date_to, status, vat_rate, total_without_vat, vat, total_with_vat, created_at, sent_at, agreed_at, cancelled_at';

    public function __construct(private Connection $connection)
    {
    }

    /**
     * @return list<array<string, mixed>> without lines, the newest first
     */
    public function list(int $estimateId): array
    {
        return array_map(
            self::act(...),
            $this->connection->fetchAllAssociative('SELECT '.self::COLUMNS.' FROM act WHERE estimate_id = ? ORDER BY number DESC', [$estimateId]),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function show(int $id): array
    {
        $act = $this->connection->fetchAssociative('SELECT '.self::COLUMNS.' FROM act WHERE id = ?', [$id]);
        if (false === $act) {
            throw new RuleViolation(RuleCode::NotFound, 'Акт не знайдено.');
        }

        $lines = $this->connection->fetchAllAssociative(
            'SELECT line_no, estimate_line_id AS line_id, name, unit, qty, price, amount FROM act_line WHERE act_id = ? ORDER BY line_no',
            [$id],
        );

        return [
            ...self::act($act),
            'lines' => array_map(static fn (array $line) => [...$line, 'qty' => Format::quantity($line['qty'])], $lines),
        ];
    }

    /**
     * @param array<string, mixed> $act
     *
     * @return array<string, mixed>
     */
    private static function act(array $act): array
    {
        $status = ActStatus::from($act['status']);

        return [
            'id' => $act['id'],
            'number' => $act['number'],
            'date_from' => $act['date_from'],
            'date_to' => $act['date_to'],
            'status' => $act['status'],
            // The screen shows a button for each and does not repeat the rule.
            'next_statuses' => array_column(array_filter(ActStatus::cases(), $status->canChangeTo(...)), 'value'),
            'vat_rate' => Format::quantity($act['vat_rate']),
            'total_without_vat' => $act['total_without_vat'],
            'vat' => $act['vat'],
            'total_with_vat' => $act['total_with_vat'],
            'sent_at' => Format::time($act['sent_at']),
            'agreed_at' => Format::time($act['agreed_at']),
            'cancelled_at' => Format::time($act['cancelled_at']),
            'created_at' => Format::time($act['created_at']),
        ];
    }
}
