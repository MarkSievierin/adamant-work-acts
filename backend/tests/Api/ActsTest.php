<?php

declare(strict_types=1);

namespace App\Tests\Api;

final class ActsTest extends ApiTestCase
{
    public function testAnActWithItsLines(): void
    {
        $this->confirm($this->proposal('m03', line: 1, qty: '35'));
        $this->confirm($this->proposal('m05', line: 3, qty: '35.5'));

        $id = $this->composeAct([1 => '1', 3 => '35.5']);

        $act = $this->api('GET', "/acts/$id");
        self::assertIsString($act['created_at']);
        unset($act['created_at']);
        self::assertSame([
            'id' => $id, 'number' => 1, 'date_from' => '2026-11-30', 'date_to' => '2026-12-07', 'status' => 'draft',
            'next_statuses' => ['sent', 'cancelled'], 'vat_rate' => '0.2',
            // 38.47 + 598.89 (598.885 is rounded up); 20 % of 637.36 is 127.472.
            'total_without_vat' => '637.36', 'vat' => '127.47', 'total_with_vat' => '764.83',
            'sent_at' => null, 'agreed_at' => null, 'cancelled_at' => null,
            'lines' => [
                ['line_no' => 1, 'line_id' => $this->lineId(1), 'name' => 'Штроблення стін під кабель (цегла)', 'unit' => 'м', 'qty' => '1', 'price' => '38.47', 'amount' => '38.47'],
                ['line_no' => 2, 'line_id' => $this->lineId(3), 'name' => 'Прокладання кабелю 3×2,5 у штробі', 'unit' => 'м', 'qty' => '35.5', 'price' => '16.87', 'amount' => '598.89'],
            ],
        ], $act);
    }

    public function testStatusesAndTheList(): void
    {
        $this->confirm($this->proposal('m03', line: 1, qty: '35'));
        $first = $this->composeAct([1 => '20']);
        $this->api('PATCH', "/acts/$first", ['status' => 'sent'], 204);
        self::assertSame(['agreed', 'cancelled'], $this->api('GET', "/acts/$first")['next_statuses']);
        $this->api('PATCH', "/acts/$first", ['status' => 'agreed'], 204);
        $second = $this->composeAct([1 => '15']);
        $this->api('PATCH', "/acts/$second", ['status' => 'cancelled'], 204);

        $acts = $this->api('GET', '/acts');

        self::assertSame([$second, $first], array_column($acts, 'id'));
        self::assertSame([2, 1], array_column($acts, 'number'));
        self::assertSame(['cancelled', 'agreed'], array_column($acts, 'status'));
        self::assertSame([[], []], array_column($acts, 'next_statuses'));
        self::assertNotNull($acts[1]['sent_at']);
        self::assertNotNull($acts[1]['agreed_at']);
        self::assertNotNull($acts[0]['cancelled_at']);
        self::assertArrayNotHasKey('lines', $acts[0]);
    }

    public function testAnActNeverReturnsToADraft(): void
    {
        $this->confirm($this->proposal('m03', line: 1, qty: '35'));
        $act = $this->composeAct([1 => '20']);

        $this->refused(409, 'status_not_allowed', 'PATCH', "/acts/$act", ['status' => 'draft']);
    }

    public function testRefusedActs(): void
    {
        $this->confirm($this->proposal('m03', line: 1, qty: '35'));
        $line = ['line_id' => $this->lineId(1), 'qty' => '1'];
        $act = static fn (array $lines, string $to = '2026-12-07'): array => ['date_from' => '2026-11-30', 'date_to' => $to, 'lines' => $lines];

        $error = $this->refused(409, 'over_available', 'POST', '/acts', $act([['qty' => '35.001'] + $line]));
        self::assertSame(['line_no' => 1, 'available' => '35'], $error['details']);
        $this->refused(422, 'repeated_line', 'POST', '/acts', $act([$line, $line]));
        $this->refused(422, 'empty_act', 'POST', '/acts', $act([]));
        $this->refused(422, 'invalid_period', 'POST', '/acts', $act([$line], '2026-11-29'));
        $this->refused(422, 'invalid_quantity', 'POST', '/acts', $act([['qty' => '0'] + $line]));
        $this->refused(404, 'not_found', 'POST', '/acts', $act([['line_id' => 999999999] + $line]));
        self::assertSame([], $this->api('GET', '/acts'));
    }

    /**
     * 999999999 × 1850.00 = 1 849 999 998 150.00, and the database keeps up to 999 999 999 999.99.
     */
    public function testATotalThatCannotBeStored(): void
    {
        $this->confirm($this->proposal('m12', line: 9, qty: '999999999'), acknowledgedExcess: '999999998');

        $this->refused(422, 'total_too_large', 'POST', '/acts', [
            'date_from' => '2026-11-30', 'date_to' => '2026-12-07', 'lines' => [['line_id' => $this->lineId(9), 'qty' => '999999999']],
        ]);

        self::assertSame(1, $this->api('GET', '/acts/'.$this->composeAct([9 => '1']))['number']);
    }

    /**
     * 500000000 × 1850.00 = 925 000 000 000.00 fits, but with VAT it is 1 110 000 000 000.00.
     */
    public function testATotalThatDoesNotFitOnlyWithVat(): void
    {
        $this->confirm($this->proposal('m12', line: 9, qty: '500000000'), acknowledgedExcess: '499999999');

        $this->refused(422, 'total_too_large', 'POST', '/acts', [
            'date_from' => '2026-11-30', 'date_to' => '2026-12-07', 'lines' => [['line_id' => $this->lineId(9), 'qty' => '500000000']],
        ]);
    }
}
