<?php

declare(strict_types=1);

namespace App\Tests\Application\Act;

use App\Application\Act\ChangeLinePrice;
use App\Enum\ActStatus;
use App\Rule\RuleCode;
use BcMath\Number;
use PHPUnit\Framework\Attributes\TestWith;

final class ChangeLinePriceTest extends ActTestCase
{
    public function testExistingActsKeepTheirPriceAndANewOneTakesTheNewPrice(): void
    {
        $this->confirmed(6, '8');
        $agreed = $this->compose([6 => '1']);
        $this->changeStatus($agreed, ActStatus::Sent, ActStatus::Agreed);
        $draft = $this->compose([6 => '2']);
        $before = [$this->document($agreed), $this->document($draft)];

        $this->changePrice(6, '48.00');

        self::assertSame($before, [$this->document($agreed), $this->document($draft)]);
        self::assertSame('45.19', $this->document($draft)[0]['price']);
        $new = $this->document($this->compose([6 => '2']))[0];
        self::assertSame(['48.00', '96.00'], [$new['price'], $new['total_without_vat']]);
    }

    /**
     * @param numeric-string $price
     */
    #[TestWith(['0', '0.00'])]
    #[TestWith(['48.500', '48.50'])]
    public function testAcceptsPrice(string $price, string $saved): void
    {
        $this->changePrice(6, $price);

        self::assertSame($saved, $this->priceOf(6));
    }

    /**
     * @param numeric-string $price
     */
    #[TestWith(['48.005'])]
    #[TestWith(['-0.01'])]
    public function testRefusesPrice(string $price): void
    {
        $this->assertRefused(RuleCode::InvalidPrice, fn () => $this->changePrice(6, $price));

        self::assertSame('45.19', $this->priceOf(6));
    }

    public function testUnknownLine(): void
    {
        $this->assertRefused(RuleCode::NotFound, fn () => $this->service(ChangeLinePrice::class)(0, new Number(1)));
    }

    /**
     * @param numeric-string $price
     */
    private function changePrice(int $line, string $price): void
    {
        $this->service(ChangeLinePrice::class)($this->lineId($line), new Number($price));
    }

    private function priceOf(int $line): string
    {
        $price = $this->connection->fetchOne('SELECT price FROM estimate_line WHERE id = ?', [$this->lineId($line)]);
        self::assertIsString($price);

        return $price;
    }
}
