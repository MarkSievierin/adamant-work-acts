<?php

declare(strict_types=1);

namespace App\Tests\Number;

use App\Number\Decimal;
use BcMath\Number;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class DecimalTest extends TestCase
{
    /**
     * @param numeric-string $expected
     */
    #[DataProvider('provideValidNumbers')]
    public function testParses(int|float|string $value, int $scale, string $expected): void
    {
        self::assertSame(0, Decimal::parse($value, $scale)->compare($expected));
    }

    /**
     * @return iterable<string, array{int|float|string, int, numeric-string}>
     */
    public static function provideValidNumbers(): iterable
    {
        yield 'integer' => [120, Decimal::QTY_SCALE, '120'];
        yield 'float from JSON' => [12.505, Decimal::QTY_SCALE, '12.505'];
        yield 'price' => ['16.87', Decimal::MONEY_SCALE, '16.87'];
        yield 'zeros after the allowed places' => ['16.8700', Decimal::MONEY_SCALE, '16.87'];
        yield 'negative' => ['-5', Decimal::QTY_SCALE, '-5'];
    }

    /**
     * @param numeric-string $value
     */
    #[TestWith(['25.000', '25'])]
    #[TestWith(['38.500', '38.5'])]
    #[TestWith(['100', '100'])]
    #[TestWith(['0.000', '0'])]
    public function testFormatsWithoutTrailingZeros(string $value, string $expected): void
    {
        self::assertSame($expected, Decimal::format(new Number($value)));
    }

    #[DataProvider('provideInvalidNumbers')]
    public function testRefuses(int|float|string $value, int $scale): void
    {
        $this->expectException(\UnexpectedValueException::class);

        Decimal::parse($value, $scale);
    }

    /**
     * @return iterable<string, array{int|float|string, int}>
     */
    public static function provideInvalidNumbers(): iterable
    {
        yield 'too many places in a price' => ['38.475', Decimal::MONEY_SCALE];
        yield 'too many places in a quantity' => [1.2345, Decimal::QTY_SCALE];
        yield 'text' => ['free', Decimal::MONEY_SCALE];
        yield 'empty' => ['', Decimal::MONEY_SCALE];
        yield 'exponent' => ['1e3', Decimal::QTY_SCALE];
        yield 'very small float' => [0.00001, Decimal::QTY_SCALE];
        yield 'comma' => ['16,87', Decimal::MONEY_SCALE];
        yield 'spaces around' => [' 5', Decimal::QTY_SCALE];
        yield 'line break at the end' => ["5\n", Decimal::QTY_SCALE];
        yield 'infinity' => [\INF, Decimal::QTY_SCALE];
    }
}
