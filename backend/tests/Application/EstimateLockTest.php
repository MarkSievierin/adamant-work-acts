<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\EstimateTransaction;
use App\Tests\DatabaseTestCase;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;

final class EstimateLockTest extends DatabaseTestCase
{
    private const string LOCK_NOT_AVAILABLE = '55P03';

    private Connection $other;
    private int $estimateId;

    protected function setUp(): void
    {
        parent::setUp();

        // A lock is visible only between two connections, so this row is committed and deleted by hand.
        $this->other = DriverManager::getConnection($this->connection->getParams());
        $this->other->insert('estimate', ['object_name' => 'Lock test', 'currency' => 'UAH', 'vat_rate' => '0.20']);
        $this->estimateId = (int) $this->other->lastInsertId();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        if ($this->other->isTransactionActive()) {
            $this->other->rollBack();
        }
        $this->other->delete('estimate', ['id' => $this->estimateId]);
        $this->other->close();
    }

    public function testOperationWaitsForAnotherOperationOnTheSameEstimate(): void
    {
        $this->other->beginTransaction();
        $this->other->executeQuery('SELECT id FROM estimate WHERE id = ? FOR UPDATE', [$this->estimateId]);
        $this->connection->executeStatement("SET LOCAL lock_timeout = '200ms'");

        $started = false;
        try {
            self::getContainer()->get(EstimateTransaction::class)->run($this->estimateId, static function () use (&$started): void {
                $started = true;
            });
        } catch (DriverException $exception) {
            self::assertSame(self::LOCK_NOT_AVAILABLE, $exception->getSQLState());
        }

        self::assertFalse($started, 'The operation started although another one holds the estimate.');
    }
}
