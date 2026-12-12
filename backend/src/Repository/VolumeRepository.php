<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\EstimateLine;
use App\Volume\LineVolume;
use BcMath\Number;
use Doctrine\DBAL\Connection;

final readonly class VolumeRepository
{
    public function __construct(private Connection $connection)
    {
    }

    /**
     * The only calculation of available volume. The period of an act does not matter here.
     *
     * The sums are in separate subqueries: joining both tables to the line would multiply their rows.
     *
     * @return array<int, LineVolume> by the id of the estimate line
     */
    public function ofEstimate(int $estimateId): array
    {
        /** @var list<array{id: int, planned: numeric-string, confirmed: numeric-string, in_acts: numeric-string}> $rows */
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT line.id, line.qty AS planned, COALESCE(work.qty, 0) AS confirmed, COALESCE(acts.qty, 0) AS in_acts
                FROM estimate_line line
                LEFT JOIN (
                    SELECT estimate_line_id, SUM(qty) AS qty
                    FROM confirmed_work
                    WHERE revoked_at IS NULL
                    GROUP BY estimate_line_id
                ) work ON work.estimate_line_id = line.id
                LEFT JOIN (
                    SELECT act_line.estimate_line_id, SUM(act_line.qty) AS qty
                    FROM act_line
                    JOIN act ON act.id = act_line.act_id
                    WHERE act.status <> 'cancelled'
                    GROUP BY act_line.estimate_line_id
                ) acts ON acts.estimate_line_id = line.id
                WHERE line.estimate_id = ?
                ORDER BY line.line_no
                SQL,
            [$estimateId],
        );

        $volumes = [];
        foreach ($rows as $row) {
            $volumes[$row['id']] = new LineVolume(new Number($row['planned']), new Number($row['confirmed']), new Number($row['in_acts']));
        }

        return $volumes;
    }

    public function ofLine(EstimateLine $line): LineVolume
    {
        return $this->ofEstimate((int) $line->estimate->id)[(int) $line->id];
    }
}
