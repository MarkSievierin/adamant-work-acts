<?php

declare(strict_types=1);

namespace App\Tests\Application\ReferenceData;

use App\Application\ReferenceData\LoadEstimate;
use App\Tests\DatabaseTestCase;

final class LoadEstimateTest extends DatabaseTestCase
{
    private LoadEstimate $loadEstimate;
    private string $json;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadEstimate = self::getContainer()->get(LoadEstimate::class);
        $this->json = (string) file_get_contents(__DIR__.'/../../../data/koshtorys.json');
    }

    public function testLoadsTheEstimateOfTheTask(): void
    {
        self::assertTrue(($this->loadEstimate)($this->json));

        self::assertSame('0.2000', $this->connection->fetchOne('SELECT vat_rate FROM estimate'));
        self::assertSame(15, $this->connection->fetchOne('SELECT count(*) FROM estimate_line'));
        self::assertSame('33684.17', $this->connection->fetchOne('SELECT sum(round(qty * price, 2)) FROM estimate_line'));
    }

    public function testRepeatedLoadKeepsThePriceChangedByTheEngineer(): void
    {
        ($this->loadEstimate)($this->json);
        $this->connection->executeStatement('UPDATE estimate_line SET price = 48.00 WHERE line_no = 6');

        self::assertFalse(($this->loadEstimate)($this->json));

        self::assertSame(15, $this->connection->fetchOne('SELECT count(*) FROM estimate_line'));
        self::assertSame('48.00', $this->connection->fetchOne('SELECT price FROM estimate_line WHERE line_no = 6'));
    }

    public function testKeepsFractionalQuantityExact(): void
    {
        ($this->loadEstimate)('{"object":"Test","currency":"UAH","vat_rate":"0.20","lines":[{"id":1,"name":"Cable","unit":"m","qty":12.505,"price":"1.10"}]}');

        self::assertSame('12.505', $this->connection->fetchOne('SELECT qty FROM estimate_line'));
    }
}
