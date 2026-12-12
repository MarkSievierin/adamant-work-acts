<?php

declare(strict_types=1);

namespace App\Tests\ReferenceData;

use App\ReferenceData\ReferenceDataLoader;
use App\Tests\DatabaseTestCase;

final class ReferenceDataLoaderTest extends DatabaseTestCase
{
    private const string DATA_DIR = __DIR__.'/../../data';

    private ReferenceDataLoader $loader;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loader = self::getContainer()->get(ReferenceDataLoader::class);
    }

    public function testLoadsTheEstimateOfTheTask(): void
    {
        self::assertTrue($this->loader->loadEstimate($this->read('koshtorys.json')));

        self::assertSame('0.2000', $this->connection->fetchOne('SELECT vat_rate FROM estimate'));
        self::assertSame(15, $this->connection->fetchOne('SELECT count(*) FROM estimate_line'));
        self::assertSame('33684.17', $this->connection->fetchOne('SELECT sum(round(qty * price, 2)) FROM estimate_line'));
    }

    public function testRepeatedLoadKeepsThePriceChangedByTheEngineer(): void
    {
        $this->loader->loadEstimate($this->read('koshtorys.json'));
        $this->connection->executeStatement('UPDATE estimate_line SET price = 48.00 WHERE line_no = 6');

        self::assertFalse($this->loader->loadEstimate($this->read('koshtorys.json')));

        self::assertSame(15, $this->connection->fetchOne('SELECT count(*) FROM estimate_line'));
        self::assertSame('48.00', $this->connection->fetchOne('SELECT price FROM estimate_line WHERE line_no = 6'));
    }

    public function testKeepsFractionalQuantityExact(): void
    {
        $this->loader->loadEstimate('{"object":"Test","currency":"UAH","vat_rate":"0.20","lines":[{"id":1,"name":"Cable","unit":"m","qty":12.505,"price":"1.10"}]}');

        self::assertSame('12.505', $this->connection->fetchOne('SELECT qty FROM estimate_line'));
    }

    public function testRepeatedLoadUpdatesChatMembers(): void
    {
        $this->loader->loadChatMembers($this->read('komanda.json'));
        $this->loader->loadChatMembers('[{"id":"petro","name":"Петро Коваль","role":"майстер"}]');

        self::assertSame(4, $this->connection->fetchOne('SELECT count(*) FROM chat_member'));
        self::assertSame('майстер', $this->connection->fetchOne("SELECT role FROM chat_member WHERE code = 'petro'"));
    }

    private function read(string $file): string
    {
        return (string) file_get_contents(self::DATA_DIR.'/'.$file);
    }
}
