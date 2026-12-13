<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Act;
use App\Entity\Estimate;
use App\Entity\EstimateLine;
use App\Rule\RuleCode;
use App\Rule\RuleViolation;
use BcMath\Number;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ActTest extends TestCase
{
    /**
     * Lines and totals are from `pryklad-aktu.json` of the task.
     */
    public function testCalculatesTheExampleOfTheCustomer(): void
    {
        $act = self::act([['31.20', '46'], ['13.90', '88'], ['24.65', '17'], ['43.50', '9']]);

        self::assertSame(
            ['1435.20', '1223.20', '419.05', '391.50'],
            array_values($act->lines->map(static fn ($line) => (string) $line->amount)->toArray()),
        );
        self::assertTotals('3468.95', '693.79', '4162.74', $act);
    }

    public function testVatIsCalculatedOnceForTheAct(): void
    {
        // By lines it would be 7.69 + 3.37 = 11.06.
        self::assertTotals('55.34', '11.07', '66.41', self::act([['38.47', '1'], ['16.87', '1']]));
    }

    public function testVatRateIsCopiedFromTheEstimate(): void
    {
        $estimate = self::estimate([['100.00', '1']], vatRate: '0.07');

        $act = self::actOf($estimate, [['line' => self::line($estimate, 1), 'qty' => new Number(1)]]);

        self::assertSame(0, $act->vatRate->compare('0.07'));
        self::assertTotals('100.00', '7.00', '107.00', $act);
    }

    /**
     * @param numeric-string $price
     * @param numeric-string $qty
     */
    #[TestWith(['16.87', '35.5', '598.89'], '598.885 goes up')]
    #[TestWith(['1.00', '0.004', '0.00'], '0.004 goes down')]
    public function testLineAmountIsRoundedHalfUp(string $price, string $qty, string $expected): void
    {
        self::assertSame($expected, (string) self::act([[$price, $qty]])->lines[0]?->amount);
    }

    public function testTotalIsTheSumOfRoundedLines(): void
    {
        // 0.005 + 0.005 is 0.01 without rounding by lines.
        self::assertTotals('0.02', '0.00', '0.02', self::act([['0.01', '0.5'], ['0.01', '0.5']]));
    }

    public function testLinesAreNumberedByTheirPositionInTheAct(): void
    {
        $estimate = self::estimate([['1.00', '1'], ['2.00', '1'], ['3.00', '1']]);
        $act = self::actOf($estimate, [['line' => self::line($estimate, 3), 'qty' => new Number(1)], ['line' => self::line($estimate, 2), 'qty' => new Number(1)]]);

        self::assertSame([1, 2], array_values($act->lines->map(static fn ($line) => $line->lineNo)->toArray()));
        self::assertSame(['Work 3', 'Work 2'], array_values($act->lines->map(static fn ($line) => $line->name)->toArray()));
    }

    /**
     * @param numeric-string $qty
     */
    #[TestWith(['0'])]
    #[TestWith(['-5'])]
    public function testRefusesQuantityThatIsNotPositive(string $qty): void
    {
        $violation = self::refusal(static fn () => self::act([['1.00', '1'], ['1.00', $qty]]));

        self::assertSame(RuleCode::InvalidQuantity, $violation->rule);
        self::assertSame(['line_no' => 2], $violation->details);
    }

    public function testRefusesTheSameLineTwice(): void
    {
        $estimate = self::estimate([['1.00', '1'], ['2.00', '1']]);
        $line = ['line' => self::line($estimate, 2), 'qty' => new Number(1)];

        $violation = self::refusal(static fn () => self::actOf($estimate, [$line, $line]));

        self::assertSame(RuleCode::RepeatedLine, $violation->rule);
        self::assertSame(['line_no' => 2], $violation->details);
    }

    public function testRefusesAnActWithoutLines(): void
    {
        self::assertSame(RuleCode::EmptyAct, self::refusal(static fn () => self::act([]))->rule);
    }

    public function testRefusesPeriodBackwards(): void
    {
        $violation = self::refusal(static fn () => self::act([['1.00', '1']], '2026-12-08', '2026-12-07'));

        self::assertSame(RuleCode::InvalidPeriod, $violation->rule);
    }

    #[DataProvider('provideOneDayPeriods')]
    public function testAcceptsOneDay(string $from, string $to): void
    {
        self::assertSame('2026-12-07', self::act([['1.00', '1']], $from, $to)->dateTo->format('Y-m-d'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideOneDayPeriods(): iterable
    {
        yield 'the same date' => ['2026-12-07', '2026-12-07'];
        yield 'the time does not matter' => ['2026-12-07 18:00', '2026-12-07 09:00'];
    }

    /**
     * @param list<array{numeric-string, numeric-string}> $lines price and quantity
     */
    private static function act(array $lines, string $from = '2026-11-30', string $to = '2026-12-07'): Act
    {
        $estimate = self::estimate($lines);
        $taken = [];
        foreach ($lines as $index => [, $qty]) {
            $taken[] = ['line' => self::line($estimate, $index + 1), 'qty' => new Number($qty)];
        }

        return self::actOf($estimate, $taken, $from, $to);
    }

    /**
     * @param list<array{line: EstimateLine, qty: Number}> $taken
     */
    private static function actOf(Estimate $estimate, array $taken, string $from = '2026-11-30', string $to = '2026-12-07'): Act
    {
        return new Act($estimate, 1, new \DateTimeImmutable($from), new \DateTimeImmutable($to), $taken, new \DateTimeImmutable('2026-12-07'));
    }

    /**
     * @param list<array{numeric-string, numeric-string}> $lines
     * @param numeric-string                              $vatRate
     */
    private static function estimate(array $lines, string $vatRate = '0.20'): Estimate
    {
        $estimate = new Estimate('Test', 'UAH', new Number($vatRate));
        foreach ($lines as $index => [$price]) {
            $estimate->addLine($index + 1, 'Work '.($index + 1), 'м', new Number(1000), new Number($price));
        }

        return $estimate;
    }

    private static function line(Estimate $estimate, int $lineNo): EstimateLine
    {
        return $estimate->lines[$lineNo - 1] ?? throw new \LogicException('No such line.');
    }

    private static function refusal(\Closure $action): RuleViolation
    {
        try {
            $action();
        } catch (RuleViolation $violation) {
            return $violation;
        }

        self::fail('The act was accepted.');
    }

    private static function assertTotals(string $withoutVat, string $vat, string $withVat, Act $act): void
    {
        self::assertSame([$withoutVat, $vat, $withVat], [(string) $act->totalWithoutVat, (string) $act->vat, (string) $act->totalWithVat]);
    }
}
