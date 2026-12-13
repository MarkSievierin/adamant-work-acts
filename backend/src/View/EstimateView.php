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
                SELECT id, object_name, currency, vat_rate,
                    (SELECT COALESCE(SUM(round(qty * price, 2)), 0.00) FROM estimate_line WHERE estimate_id = estimate.id) AS total_without_vat,
                    (SELECT COALESCE(SUM(total_without_vat), 0.00) FROM act WHERE estimate_id = estimate.id AND status <> 'cancelled') AS acts_total_without_vat
                FROM estimate
                WHERE id = ?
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
