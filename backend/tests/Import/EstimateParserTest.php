<?php

declare(strict_types=1);

namespace App\Tests\Import;

use App\Import\EstimateParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EstimateParserTest extends TestCase
{
    public function testReadsTheEstimateOfTheTask(): void
    {
        $estimate = (new EstimateParser())->parse((string) file_get_contents(__DIR__.'/../../data/koshtorys.json'));

        self::assertSame('Офіс, вул. Вигадана, 7 (180 м²)', $estimate->objectName);
        self::assertCount(15, $estimate->lines);
        $cable = $estimate->lines[2];
        self::assertNotNull($cable);
        self::assertSame(3, $cable->lineNo);
        self::assertSame('м', $cable->unit);
        self::assertSame(0, $cable->qty->compare('160'));
        self::assertSame(0, $cable->price->compare('16.87'));
    }

    #[DataProvider('provideInvalidEstimates')]
    public function testRefusesAnInvalidEstimate(string $json, string $message): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage($message);

        (new EstimateParser())->parse($json);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideInvalidEstimates(): iterable
    {
        $estimate = static fn (string $vatRate, string $qty, string $price): string => \sprintf(
            '{"object":"Test","currency":"UAH","vat_rate":"%s","lines":[{"id":1,"name":"Cable","unit":"m","qty":%s,"price":"%s"}]}',
            $vatRate,
            $qty,
            $price,
        );

        yield 'no lines' => ['{"object":"Test","currency":"UAH","vat_rate":"0.20"}', 'no lines'];
        yield 'empty lines' => ['{"object":"Test","currency":"UAH","vat_rate":"0.20","lines":[]}', 'no lines'];
        yield 'price with 3 decimal places' => [$estimate('0.20', '1', '38.475'), '38.475'];
        yield 'quantity with 4 decimal places' => [$estimate('0.20', '1.2345', '1'), '1.2345'];
        yield 'VAT rate with 5 decimal places' => [$estimate('0.20001', '1', '1'), '0.20001'];
    }
}
