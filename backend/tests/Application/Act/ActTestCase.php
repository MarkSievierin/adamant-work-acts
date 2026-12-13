<?php

declare(strict_types=1);

namespace App\Tests\Application\Act;

use App\Application\Act\ChangeActStatus;
use App\Enum\ActStatus;
use App\Repository\VolumeRepository;
use App\Tests\Application\Volume\VolumeTestCase;

abstract class ActTestCase extends VolumeTestCase
{
    protected function confirmed(int $line, string $qty): void
    {
        $this->confirm($this->proposal('m01', line: $line, qty: $qty));
    }

    protected function changeStatus(int $actId, ActStatus ...$statuses): void
    {
        foreach ($statuses as $status) {
            $this->service(ChangeActStatus::class)($actId, $status);
        }
    }

    /**
     * @param numeric-string $expected
     */
    protected function assertAvailable(int $line, string $expected): void
    {
        $available = $this->service(VolumeRepository::class)->ofEstimate($this->estimateId())[$this->lineId($line)]->available;

        self::assertSame(0, $available->compare($expected), \sprintf('Available volume of line %d is %s', $line, $available));
    }

    protected function assertActCount(int $expected): void
    {
        self::assertSame($expected, $this->connection->fetchOne('SELECT count(*) FROM act'));
    }

    /**
     * Everything that the customer sees, to check that nothing has changed.
     *
     * @return list<array<string, mixed>>
     */
    protected function document(int $actId): array
    {
        return $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT act.number, act.date_from, act.date_to, act.status, act.vat_rate, act.total_without_vat, act.vat, act.total_with_vat,
                    act.sent_at, act.agreed_at, act.cancelled_at,
                    line.line_no, line.name, line.unit, trim_scale(line.qty)::text AS qty, line.price, line.amount
                FROM act JOIN act_line line ON line.act_id = act.id
                WHERE act.id = ?
                ORDER BY line.line_no
                SQL,
            [$actId],
        );
    }
}
