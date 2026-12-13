<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\Act\ChangeActStatus;
use App\Application\Act\ChangeLinePrice;
use App\Application\Act\ComposeAct;
use App\Application\Chat\ImportChat;
use App\Application\EstimateTransaction;
use App\Application\Volume\AcceptExtraWork;
use App\Application\Volume\AddProposal;
use App\Application\Volume\AgreeWithDuplicate;
use App\Application\Volume\ChangeConfirmedWork;
use App\Application\Volume\ConfirmProposal;
use App\Application\Volume\RejectProposal;
use App\Enum\ActStatus;
use App\Tests\CommittedEstimate;
use App\Tests\DatabaseTestCase;
use BcMath\Number;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A lock is visible only between two connections, so these rows are committed and deleted by hand.
 */
final class EstimateLockTest extends DatabaseTestCase
{
    private const string LOCK_NOT_AVAILABLE = '55P03';

    private Connection $other;
    private CommittedEstimate $estimate;
    private int $actId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->other = DriverManager::getConnection($this->connection->getParams());
        $this->estimate = new CommittedEstimate($this->other);
        $this->actId = $this->estimate->addSentAct();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        if ($this->other->isTransactionActive()) {
            $this->other->rollBack();
        }
        $this->estimate->delete();
        $this->other->close();
    }

    /**
     * @param \Closure(self): mixed $operation
     */
    #[DataProvider('provideOperations')]
    public function testOperationWaitsForAnotherOneOnTheSameEstimate(\Closure $operation): void
    {
        $this->other->beginTransaction();
        $this->other->executeQuery('SELECT id FROM estimate WHERE id = ? FOR UPDATE', [$this->estimate->estimateId]);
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

        yield 'transaction' => [static fn (self $test) => $container()->get(EstimateTransaction::class)->run($test->estimate->estimateId, static fn () => null)];
        yield 'import a chat' => [static fn (self $test) => $container()->get(ImportChat::class)($test->estimate->estimateId, 'chat.json', (string) file_get_contents(__DIR__.'/../../data/povidomlennya.json'))];
        yield 'add by hand' => [static fn (self $test) => $container()->get(AddProposal::class)($test->estimate->messageId, $test->estimate->lineId, new Number(5))];
        yield 'confirm' => [static fn (self $test) => $container()->get(ConfirmProposal::class)($test->estimate->proposalId)];
        yield 'reject' => [static fn (self $test) => $container()->get(RejectProposal::class)($test->estimate->proposalId)];
        yield 'change' => [static fn (self $test) => $container()->get(ChangeConfirmedWork::class)($test->estimate->workId)];
        yield 'agree with a duplicate' => [static fn (self $test) => $container()->get(AgreeWithDuplicate::class)($test->estimate->proposalId)];
        yield 'accept an extra work' => [static fn (self $test) => $container()->get(AcceptExtraWork::class)($test->estimate->proposalId)];
        yield 'compose an act' => [static fn (self $test) => $container()->get(ComposeAct::class)(
            $test->estimate->estimateId,
            new \DateTimeImmutable('2026-11-30'),
            new \DateTimeImmutable('2026-12-07'),
            [['estimateLineId' => $test->estimate->lineId, 'qty' => new Number(20)]],
        )];
        yield 'change the status of an act' => [static fn (self $test) => $container()->get(ChangeActStatus::class)($test->actId, ActStatus::Agreed)];
        yield 'change a price' => [static fn (self $test) => $container()->get(ChangeLinePrice::class)($test->estimate->lineId, new Number(2))];
    }
}
