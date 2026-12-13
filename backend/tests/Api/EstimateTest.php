<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Enum\ActStatus;

final class EstimateTest extends ApiTestCase
{
    public function testTheExampleOfTheTask(): void
    {
        $this->confirm($this->proposal('m01', line: 1, qty: '120'));
        $this->actHolds(1, '100', ActStatus::Agreed);
        $this->actHolds(1, '15', ActStatus::Cancelled);

        self::assertSame([
            'id' => $this->lineId(1),
            'line_no' => 1,
            'name' => 'Штроблення стін під кабель (цегла)',
            'unit' => 'м',
            'price' => '38.47',
            'planned' => '120',
            'confirmed' => '120',
            'in_acts' => '100',
            'available' => '20',
            'over_estimate' => '0',
        ], $this->estimateLine(1));
    }

    public function testTotals(): void
    {
        $this->confirm($this->proposal('m01', line: 1, qty: '120'));
        $this->actHolds(1, '100', ActStatus::Sent);
        $this->actHolds(1, '15', ActStatus::Cancelled);

        $estimate = $this->api('GET', '/estimate');

        self::assertSame('Офіс, вул. Вигадана, 7 (180 м²)', $estimate['object_name']);
        self::assertSame('UAH', $estimate['currency']);
        self::assertSame('0.2', $estimate['vat_rate']);
        // The sum of quantity × price over the 15 lines, by hand.
        self::assertSame('33684.17', $estimate['total_without_vat']);
        // 100 × 38.47
        self::assertSame('3847.00', $estimate['acts_total_without_vat']);
        // 33684.17 − 3847.00: the cancelled act takes nothing.
        self::assertSame('29837.17', $estimate['rest_without_vat']);
        self::assertSame(range(1, 15), array_column($estimate['lines'], 'line_no'));
    }

    public function testWithoutActsTheirTotalIsZero(): void
    {
        $estimate = $this->api('GET', '/estimate');

        self::assertSame('0.00', $estimate['acts_total_without_vat']);
        self::assertSame('33684.17', $estimate['rest_without_vat']);
    }

    public function testActsAboveTheEstimateMakeTheRestNegative(): void
    {
        $this->confirm($this->proposal('m01', line: 1, qty: '1000'), acknowledgedExcess: '880');
        $this->actHolds(1, '1000');

        // 33684.17 − 1000 × 38.47
        self::assertSame('-4785.83', $this->api('GET', '/estimate')['rest_without_vat']);
    }

    public function testExcessOverTheEstimate(): void
    {
        $this->confirm($this->proposal('m14', line: 3, qty: '185.5'), acknowledgedExcess: '25.5');

        $line = $this->estimateLine(3);

        self::assertSame(['160', '185.5', '185.5', '25.5'], [$line['planned'], $line['confirmed'], $line['available'], $line['over_estimate']]);
    }

    public function testVolumeBelowTheEstimateIsNoExcess(): void
    {
        $this->confirm($this->proposal('m03', line: 1, qty: '35'));

        self::assertSame('0', $this->estimateLine(1)['over_estimate']);
    }

    public function testPriceIsChanged(): void
    {
        $this->confirm($this->proposal('m09', line: 6, qty: '2'));
        $this->actHolds(6, '1');

        $this->api('PATCH', '/estimate-lines/'.$this->lineId(6), ['price' => '48.00'], 204);

        self::assertSame('48.00', $this->estimateLine(6)['price']);
        self::assertSame('45.19', $this->connection->fetchOne('SELECT price FROM act_line'));
    }

    public function testPricesThatCannotBeStored(): void
    {
        foreach (['-1', '1000000000000'] as $price) {
            $this->refused(422, 'invalid_price', 'PATCH', '/estimate-lines/'.$this->lineId(6), ['price' => $price]);
        }
        $this->api('PATCH', '/estimate-lines/'.$this->lineId(6), ['price' => '999999999999.99'], 204);
    }
}
