<?php

declare(strict_types=1);

namespace App\Tests\Application\Act;

use App\Enum\ActStatus;
use App\Number\Decimal;
use App\Rule\RuleCode;
use App\Rule\RuleViolation;

final class ComposeActTest extends ActTestCase
{
    public function testDraftHoldsCopiesAndAmounts(): void
    {
        $this->confirmed(3, '35.5');
        $this->confirmed(1, '1');

        // 35.5 × 16.87 = 598.885; 598.89 + 38.47 = 637.36; 20 % is 127.472.
        $act = $this->compose([3 => '35.5', 1 => '1']);

        $header = [
            'number' => 1, 'date_from' => '2026-11-30', 'date_to' => '2026-12-07', 'status' => 'draft', 'vat_rate' => '0.2000',
            'total_without_vat' => '637.36', 'vat' => '127.47', 'total_with_vat' => '764.83',
            'sent_at' => null, 'agreed_at' => null, 'cancelled_at' => null,
        ];
        self::assertSame([
            [...$header, 'line_no' => 1, 'name' => 'Прокладання кабелю 3×2,5 у штробі', 'unit' => 'м', 'qty' => '35.5', 'price' => '16.87', 'amount' => '598.89'],
            [...$header, 'line_no' => 2, 'name' => 'Штроблення стін під кабель (цегла)', 'unit' => 'м', 'qty' => '1', 'price' => '38.47', 'amount' => '38.47'],
        ], $this->document($act));
    }

    public function testExampleOfTheTask(): void
    {
        $this->confirmed(1, '120');
        $first = $this->compose([1 => '100']);
        $this->changeStatus($first, ActStatus::Sent, ActStatus::Agreed);
        $this->assertAvailable(1, '20');

        $second = $this->compose([1 => '15']);
        $this->assertAvailable(1, '5');

        $this->changeStatus($second, ActStatus::Cancelled);
        $this->assertAvailable(1, '20');
        self::assertSame('100', $this->document($first)[0]['qty']);
    }

    public function testRefusesMoreThanAvailable(): void
    {
        $this->confirmed(1, '20');

        $violation = $this->assertRefused(RuleCode::OverAvailable, fn () => $this->compose([1 => '21']));

        self::assertSame(['line_no' => 1, 'available' => '20'], $violation->details);
        $this->assertActCount(0);
    }

    public function testVolumeOfADraftIsNotAvailable(): void
    {
        $this->confirmed(1, '20');
        $this->compose([1 => '20']);

        $violation = $this->assertRefused(RuleCode::OverAvailable, fn () => $this->compose([1 => '0.001']));

        self::assertSame('0', $violation->details['available']);
        $this->assertActCount(1);
    }

    public function testTakesConfirmedVolumeAboveTheEstimate(): void
    {
        $this->confirm($this->proposal('m14', line: 3, qty: '185'), acknowledgedExcess: '25');

        $this->compose([3 => '185']);

        $this->assertAvailable(3, '0');
    }

    public function testOneInvalidLineRefusesTheWholeAct(): void
    {
        $this->confirmed(1, '35');
        $this->confirmed(2, '60');

        $violation = $this->assertRefused(RuleCode::OverAvailable, fn () => $this->compose([1 => '10', 2 => '61']));

        self::assertSame(['line_no' => 2, 'available' => '60'], $violation->details);
        $this->assertActCount(0);
        $this->assertAvailable(1, '35');
    }

    public function testRefusesTheSameLineTwice(): void
    {
        $this->confirmed(1, '20');
        $line = ['estimateLineId' => $this->lineId(1), 'qty' => Decimal::parse('20', Decimal::QTY_SCALE)];

        $violation = $this->assertRefused(RuleCode::RepeatedLine, fn () => $this->composeLines([$line, $line]));

        self::assertSame(['line_no' => 1], $violation->details);
        $this->assertActCount(0);
    }

    public function testRefusesZeroQuantity(): void
    {
        $this->confirmed(1, '20');

        $this->assertRefused(RuleCode::InvalidQuantity, fn () => $this->compose([1 => '0']));

        $this->assertActCount(0);
    }

    public function testRefusesALineOfAnotherEstimate(): void
    {
        $this->confirmed(1, '20');
        $this->connection->insert('estimate', ['object_name' => 'Other', 'currency' => 'UAH', 'vat_rate' => '0.20']);
        $other = (int) $this->connection->lastInsertId();
        $line = ['estimateLineId' => $this->lineId(1), 'qty' => Decimal::parse('20', Decimal::QTY_SCALE)];

        $this->assertRefused(RuleCode::NotFound, fn () => $this->composeLines([$line], $other));

        $this->assertActCount(0);
    }

    public function testRefusesAnActWithoutLines(): void
    {
        $this->assertRefused(RuleCode::EmptyAct, fn () => $this->compose([]));

        $this->assertActCount(0);
    }

    public function testRefusesPeriodBackwards(): void
    {
        $this->confirmed(1, '20');

        $this->assertRefused(RuleCode::InvalidPeriod, fn () => $this->compose([1 => '20'], '2026-12-08', '2026-12-07'));

        $this->assertActCount(0);
    }

    public function testNextActTakesForgottenVolumeOfTheSamePeriod(): void
    {
        $this->confirmed(1, '35');
        $first = $this->compose([1 => '35']);
        $this->changeStatus($first, ActStatus::Sent, ActStatus::Agreed);
        $this->confirmed(1, '10');

        $second = $this->compose([1 => '10']);

        self::assertSame('10', $this->document($second)[0]['qty']);
        $this->assertAvailable(1, '0');
    }

    public function testNumberOfACancelledActIsNotReused(): void
    {
        $this->confirmed(1, '35');
        $this->compose([1 => '10']);
        $second = $this->compose([1 => '10']);
        $this->changeStatus($second, ActStatus::Cancelled);

        self::assertSame(3, $this->document($this->compose([1 => '10']))[0]['number']);
    }

    public function testEveryEstimateHasItsOwnNumbers(): void
    {
        $this->confirmed(1, '35');
        $this->connection->insert('estimate', ['object_name' => 'Other', 'currency' => 'UAH', 'vat_rate' => '0.20']);
        $this->connection->insert('act', [
            'estimate_id' => $this->connection->lastInsertId(), 'number' => 7, 'date_from' => '2026-11-30', 'date_to' => '2026-12-07',
            'status' => 'draft', 'vat_rate' => '0.20', 'total_without_vat' => '0', 'vat' => '0', 'total_with_vat' => '0', 'created_at' => '2026-12-07',
        ]);
        $estimate = (int) $this->connection->fetchOne('SELECT min(id) FROM estimate');

        $act = $this->composeLines([['estimateLineId' => $this->lineId(1), 'qty' => Decimal::parse('10', Decimal::QTY_SCALE)]], $estimate);

        self::assertSame(1, $this->document($act)[0]['number']);
    }

    public function testUnknownEstimate(): void
    {
        $this->expectException(RuleViolation::class);

        $this->composeLines([], 0);
    }
}
