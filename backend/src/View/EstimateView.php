<?php

declare(strict_types=1);

namespace App\View;

use App\Number\Decimal;
use App\Repository\VolumeRepository;
use Doctrine\DBAL\Connection;

final readonly class EstimateView
{
    public function __construct(private Connection $connection, private VolumeRepository $volumes)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function show(int $estimateId): array
    {
        $estimate = $this->connection->fetchAssociative(
            <<<'SQL'
                SELECT estimate.id, estimate.object_name, estimate.currency, estimate.vat_rate,
                    planned.total AS total_without_vat, acts.total AS acts_total_without_vat, planned.total - acts.total AS rest_without_vat
                FROM estimate
                CROSS JOIN LATERAL (SELECT COALESCE(SUM(round(qty * price, 2)), 0.00) AS total FROM estimate_line WHERE estimate_id = estimate.id) planned
                CROSS JOIN LATERAL (SELECT COALESCE(SUM(total_without_vat), 0.00) AS total FROM act WHERE estimate_id = estimate.id AND status <> 'cancelled') acts
                WHERE estimate.id = ?
                SQL,
            [$estimateId],
        );
        \assert(false !== $estimate);

        $volumes = $this->volumes->ofEstimate($estimateId);
        $lines = [];
        foreach ($this->connection->fetchAllAssociative('SELECT id, line_no, name, unit, price FROM estimate_line WHERE estimate_id = ? ORDER BY line_no', [$estimateId]) as $line) {
            $volume = $volumes[$line['id']];
            $lines[] = [
                ...$line,
                'planned' => Decimal::format($volume->planned),
                'confirmed' => Decimal::format($volume->confirmed),
                'in_acts' => Decimal::format($volume->inActs),
                'available' => Decimal::format($volume->available),
                'over_estimate' => Decimal::format($volume->overEstimate),
            ];
        }

        return [...$estimate, 'vat_rate' => Format::quantity($estimate['vat_rate']), 'lines' => $lines];
    }
}
