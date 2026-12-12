<?php

declare(strict_types=1);

namespace App\Import;

use App\Entity\Estimate;
use App\Number\Decimal;

/**
 * Reads the format of `koshtorys.json`.
 */
final readonly class EstimateParser
{
    /**
     * @throws \JsonException
     * @throws \UnexpectedValueException
     */
    public function parse(string $json): Estimate
    {
        /** @var array{object: string, currency: string, vat_rate: string, lines?: list<array{id: int, name: string, unit: string, qty: int|float, price: string}>} $data */
        $data = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);

        // The estimate is loaded only once, so a broken file must not get into the database.
        $lines = $data['lines'] ?? [];
        if ([] === $lines) {
            throw new \UnexpectedValueException('The estimate has no lines.');
        }

        $estimate = new Estimate($data['object'], $data['currency'], Decimal::parse($data['vat_rate'], Decimal::RATE_SCALE));
        foreach ($lines as $line) {
            $estimate->addLine(
                $line['id'],
                $line['name'],
                $line['unit'],
                Decimal::parse($line['qty'], Decimal::QTY_SCALE),
                Decimal::parse($line['price'], Decimal::MONEY_SCALE),
            );
        }

        return $estimate;
    }
}
