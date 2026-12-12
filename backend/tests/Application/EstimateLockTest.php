<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\EstimateTransaction;
use App\Application\Volume\AcceptExtraWork;
use App\Application\Volume\AgreeWithDuplicate;
use App\Application\Volume\ChangeConfirmedWork;
use App\Application\Volume\ConfirmProposal;
use App\Application\Volume\RejectProposal;
use App\Tests\DatabaseTestCase;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A lock is visible only between two connections, so these rows are committed and deleted by hand.
 */
final class EstimateLockTest extends DatabaseTestCase
{
    private const string NOW = '2026-12-07T18:00:00+02:00';
    private const string LOCK_NOT_AVAILABLE = '55P03';

    private Connection $other;

    /** @var array<string, int> */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->other = DriverManager::getConnection($this->connection->getParams());
        $this->insert('estimate', ['object_name' => 'Lock test', 'currency' => 'UAH', 'vat_rate' => '0.20']);
        $this->insert('estimate_line', ['estimate_id' => $this->ids['estimate'], 'line_no' => 1, 'name' => 'Cable', 'unit' => 'м', 'qty' => '160', 'price' => '1']);
        $this->insert('chat_import', ['estimate_id' => $this->ids['estimate'], 'filename' => 'chat.json', 'created_at' => self::NOW]);
        $this->insert('chat_message', [
            'estimate_id' => $this->ids['estimate'], 'chat_import_id' => $this->ids['chat_import'], 'chat' => 'Lock test', 'external_id' => 'm01',
            'author' => 'petro', 'sent_at' => self::NOW, 'attachments' => '[]', 'extraction_status' => 'done',
        ]);
        $this->insert('proposal', [
            'chat_message_id' => $this->ids['chat_message'], 'kind' => 'work', 'estimate_line_id' => $this->ids['estimate_line'], 'qty' => '40',
            'approximate' => 'false', 'status' => 'pending', 'created_at' => self::NOW,
        ]);
        $this->insert('confirmed_work', [
            'proposal_id' => $this->ids['proposal'], 'estimate_line_id' => $this->ids['estimate_line'], 'qty' => '40', 'confirmed_at' => self::NOW,
        ]);
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        if ($this->other->isTransactionActive()) {
            $this->other->rollBack();
        }
        foreach (array_reverse($this->ids) as $table => $id) {
            $this->other->delete($table, ['id' => $id]);
        }
        $this->other->close();
    }

    /**
     * @param \Closure(self): mixed $operation
     */
    #[DataProvider('provideOperations')]
    public function testOperationWaitsForAnotherOneOnTheSameEstimate(\Closure $operation): void
    {
        $this->other->beginTransaction();
        $this->other->executeQuery('SELECT id FROM estimate WHERE id = ? FOR UPDATE', [$this->ids['estimate']]);
        $this->connection->executeStatement("SET LOCAL lock_timeout = '200ms'");

        try {
            $operation($this);
            self::fail('The operation did not wait for the lock.');
        } catch (DriverException $exception) {
            self::assertSame(self::LOCK_NOT_AVAILABLE, $exception->getSQLState());
        }
    }

    /**
     * @return iterable<string, array{\Closure(self): mixed}>
     */
    public static function provideOperations(): iterable
    {
        $container = self::getContainer(...);

        yield 'transaction' => [static fn (self $test) => $container()->get(EstimateTransaction::class)->run($test->ids['estimate'], static fn () => null)];
        yield 'confirm' => [static fn (self $test) => $container()->get(ConfirmProposal::class)($test->ids['proposal'])];
        yield 'reject' => [static fn (self $test) => $container()->get(RejectProposal::class)($test->ids['proposal'])];
        yield 'change' => [static fn (self $test) => $container()->get(ChangeConfirmedWork::class)($test->ids['confirmed_work'])];
        yield 'agree with a duplicate' => [static fn (self $test) => $container()->get(AgreeWithDuplicate::class)($test->ids['proposal'])];
        yield 'accept an extra work' => [static fn (self $test) => $container()->get(AcceptExtraWork::class)($test->ids['proposal'])];
    }

    /**
     * @param array<string, scalar> $row
     */
    private function insert(string $table, array $row): void
    {
        $this->other->insert($table, $row);
        $this->ids[$table] = (int) $this->other->lastInsertId();
    }
}
