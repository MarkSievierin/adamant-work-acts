<?php

declare(strict_types=1);

namespace App\Tests\Rule;

use App\Rule\Quantity;
use App\Rule\RuleCode;
use App\Rule\RuleViolation;
use BcMath\Number;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\TestCase;

/**
 * The column is numeric(12,3).
 */
final class QuantityTest extends TestCase
{
    #[DoesNotPerformAssertions]
    public function testQuantitiesThatFit(): void
    {
        foreach (['0.001', '35.5', '35.5000', '999999999.999'] as $qty) {
            Quantity::assertValid(new Number($qty));
        }
    }

    /**
     * @param numeric-string $qty
     */
    #[DataProvider('provideWrongQuantities')]
    public function testWrongQuantities(string $qty): void
    {
        try {
            Quantity::assertValid(new Number($qty), 3);
        } catch (RuleViolation $violation) {
            self::assertSame(RuleCode::InvalidQuantity, $violation->rule);
            self::assertStringStartsWith('Рядок 3: ', $violation->getMessage());
            self::assertSame(['line_no' => 3], $violation->details);

            return;
        }

        self::fail('The quantity is accepted.');
    }

    /**
     * @return iterable<string, array{numeric-string}>
     */
    public static function provideWrongQuantities(): iterable
    {
        yield 'zero' => ['0'];
        yield 'negative' => ['-5'];
        yield 'four decimal places' => ['35.1234'];
        yield 'too large' => ['1000000000'];
    }
}
