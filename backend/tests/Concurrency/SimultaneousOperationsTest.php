<?php

declare(strict_types=1);

namespace App\Tests\Concurrency;

use App\Tests\CommittedEstimate;
use App\Tests\Extraction\WaitingModel;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Two requests at the same moment, as two real processes. The test holds the estimate until both
 * of them wait, then lets them go. Two connections inside one process cannot wait at the same time.
 *
 * The processes see only committed data, so there is no common rollback here.
 */
final class SimultaneousOperationsTest extends KernelTestCase
{
    private const int TIMEOUT_SECONDS = 20;

    private Connection $connection;
    private CommittedEstimate $estimate;

    /** @var list<OperationProcess> */
    private array $processes = [];

    protected function setUp(): void
    {
        $this->connection = self::getContainer()->get(Connection::class);
        $this->estimate = new CommittedEstimate($this->connection);
    }

    protected function tearDown(): void
    {
        if ($this->connection->isTransactionActive()) {
            $this->connection->rollBack();
        }
        $this->connection->executeQuery('SELECT pg_advisory_unlock_all()');
        foreach ($this->processes as $process) {
            $process->stop();
        }
        $this->estimate->delete();
        parent::tearDown();
    }

    public function testTwoActsWithTheSameVolume(): void
    {
        $results = $this->runTogether(['compose', $this->estimate->estimateId], ['compose', $this->estimate->estimateId]);

        self::assertEqualsCanonicalizing(['ok', 'over_available'], $results);
        self::assertSame(1, $this->connection->fetchOne('SELECT count(*) FROM act WHERE estimate_id = ?', [$this->estimate->estimateId]));
        $this->assertVolume(confirmed: '20', inActs: '20');
    }

    public function testTwoImportsOfOneFile(): void
    {
        $results = $this->runTogether(['import', $this->estimate->estimateId], ['import', $this->estimate->estimateId]);

        self::assertSame(['ok', 'ok'], $results);
        self::assertSame(20, $this->connection->fetchOne(
            "SELECT count(*) FROM chat_message WHERE estimate_id = ? AND chat = 'Вигадана 7 — монтаж'",
            [$this->estimate->estimateId],
        ));
    }

    public function testTwoStartsOfTheExtraction(): void
    {
        $this->estimate->addPendingMessage();

        $results = $this->runTogether(['queue', $this->estimate->estimateId], ['queue', $this->estimate->estimateId]);

        self::assertEqualsCanonicalizing(['ok', 'extraction_active'], $results);
        self::assertSame(['queued'], $this->runStatuses());
    }

    /**
     * The second worker must not take the run of the first one for an interrupted one.
     */
    public function testASecondWorkerWaits(): void
    {
        $message = $this->estimate->addPendingMessage();
        $this->estimate->addQueuedRun();
        $this->connection->executeQuery('SELECT pg_advisory_lock(?)', [WaitingModel::LOCK]);
        $this->start('work', 0);
        $this->start('work', 0);
        self::assertSame(['running'], $this->runStatuses());

        $this->connection->executeQuery('SELECT pg_advisory_unlock(?)', [WaitingModel::LOCK]);

        self::assertSame(['ok', 'ok'], $this->results());
        self::assertSame(['ok'], $this->runStatuses());
        $this->assertOneProposal($message, 'model');
    }

    public function testAKilledWorkerLeavesNoActiveRun(): void
    {
        $this->estimate->addPendingMessage();
        $this->estimate->addQueuedRun();
        $this->connection->executeQuery('SELECT pg_advisory_lock(?)', [WaitingModel::LOCK]);
        $this->start('work', 0);
        $this->processes[0]->stop();
        $this->processes = [];
        self::assertSame(['running'], $this->runStatuses());

        $worker = new OperationProcess('work', 0, $this->estimate->lineId);
        $this->processes[] = $worker;

        self::assertSame('ok', $worker->result(self::TIMEOUT_SECONDS));
        self::assertSame(['failed'], $this->runStatuses());
        self::assertSame('pending', $this->connection->fetchOne("SELECT extraction_status FROM chat_message WHERE external_id = 'm02' AND estimate_id = ?", [$this->estimate->estimateId]));
    }

    /**
     * The engineer is not blocked while the model is answering, and the work is not proposed twice.
     */
    public function testManualEntryDuringARun(): void
    {
        $message = $this->estimate->addPendingMessage();
        $this->estimate->addQueuedRun();
        $this->connection->executeQuery('SELECT pg_advisory_lock(?)', [WaitingModel::LOCK]);
        $this->start('work', 0);

        $manual = new OperationProcess('add', $message, $this->estimate->lineId);
        $this->processes[] = $manual;
        // The run still waits for the model, so this result comes only if it holds no lock.
        self::assertSame('ok', $manual->result(self::TIMEOUT_SECONDS));
        $this->assertOneProposal($message, 'engineer');

        $this->connection->executeQuery('SELECT pg_advisory_unlock(?)', [WaitingModel::LOCK]);
        self::assertSame(['ok', 'ok'], $this->results());
        $this->assertOneProposal($message, 'engineer');
        self::assertSame('skipped', $this->connection->fetchOne('SELECT outcome FROM extraction_run_message WHERE chat_message_id = ?', [$message]));
    }

    public function testADoubleClickOnNoWork(): void
    {
        $message = $this->estimate->addPendingMessage();

        $results = $this->runTogether(['no-work', $message], ['no-work', $message]);

        self::assertEqualsCanonicalizing(['ok', 'already_processed'], $results);
        $this->assertOneProposal($message, 'engineer');
    }

    public function testNoWorkDuringARun(): void
    {
        $message = $this->estimate->addPendingMessage();
        $this->estimate->addQueuedRun();
        $this->connection->executeQuery('SELECT pg_advisory_lock(?)', [WaitingModel::LOCK]);
        $this->start('work', 0);

        $noWork = new OperationProcess('no-work', $message, $this->estimate->lineId);
        $this->processes[] = $noWork;
        // The run still waits for the model, so this result comes only if it holds no lock.
        self::assertSame('ok', $noWork->result(self::TIMEOUT_SECONDS));

        $this->connection->executeQuery('SELECT pg_advisory_unlock(?)', [WaitingModel::LOCK]);
        self::assertSame(['ok', 'ok'], $this->results());
        $this->assertOneProposal($message, 'engineer');
        self::assertSame('none', $this->connection->fetchOne('SELECT kind FROM proposal WHERE chat_message_id = ?', [$message]));
    }

    public function testAgreementAndCancellationOfOneAct(): void
    {
        $act = $this->estimate->addSentAct();

        $results = $this->runTogether(['agree', $act], ['cancel', $act]);

        self::assertEqualsCanonicalizing(['ok', 'status_not_allowed'], $results);
        $winner = 'ok' === $results[0] ? 'agreed' : 'cancelled';
        self::assertSame($winner, $this->connection->fetchOne('SELECT status FROM act WHERE id = ?', [$act]));
    }

    /**
     * The process that starts to wait first usually goes first, so both orders are tried.
     */
    #[DataProvider('provideDecisions')]
    public function testActAndADecisionAboutItsVolume(string $decision, string $leftWithoutAct, bool $actIsFirst): void
    {
        $compose = ['compose', $this->estimate->estimateId];
        $decide = [$decision, 'reject' === $decision ? $this->estimate->proposalId : $this->estimate->workId];

        $results = $actIsFirst ? $this->runTogether($compose, $decide) : array_reverse($this->runTogether($decide, $compose));

        if ('ok' === $results[0]) {
            self::assertSame(['ok', 'below_acts'], $results);
            $this->assertVolume(confirmed: '20', inActs: '20');
        } else {
            self::assertSame(['over_available', 'ok'], $results);
            $this->assertVolume(confirmed: $leftWithoutAct, inActs: '0');
        }
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function provideDecisions(): iterable
    {
        yield 'act, then rejection' => ['reject', '0', true];
        yield 'rejection, then act' => ['reject', '0', false];
        yield 'act, then reduction' => ['reduce', '10', true];
        yield 'reduction, then act' => ['reduce', '10', false];
    }

    /**
     * @param array{string, int} $first
     * @param array{string, int} $second
     *
     * @return list<string>
     */
    private function runTogether(array $first, array $second): array
    {
        $this->lockEstimate();
        $this->start(...$first);
        $this->start(...$second);
        $this->connection->commit();

        return $this->results();
    }

    private function lockEstimate(): void
    {
        $this->connection->beginTransaction();
        // Fails instead of hanging when somebody holds the estimate while the model is answering.
        $this->connection->executeStatement("SET LOCAL lock_timeout = '2s'");
        $this->connection->executeQuery('SELECT id FROM estimate WHERE id = ? FOR UPDATE', [$this->estimate->estimateId]);
    }

    private function start(string $operation, int $id): void
    {
        $this->processes[] = new OperationProcess($operation, $id, $this->estimate->lineId);
        $this->waitUntilBlocked(\count($this->processes));
    }

    /**
     * @return list<string>
     */
    private function results(): array
    {
        return array_map(static fn (OperationProcess $process) => $process->result(), $this->processes);
    }

    /**
     * @return list<mixed>
     */
    private function runStatuses(): array
    {
        return $this->connection->fetchFirstColumn('SELECT status FROM extraction_run WHERE estimate_id = ? ORDER BY id', [$this->estimate->estimateId]);
    }

    private function assertOneProposal(int $message, string $source): void
    {
        self::assertSame(['count' => 1, 'processed_by' => $source], $this->connection->fetchAssociative(
            'SELECT (SELECT count(*) FROM proposal WHERE chat_message_id = message.id) AS count, processed_by FROM chat_message message WHERE id = ?',
            [$message],
        ));
    }

    private function waitUntilBlocked(int $expected): void
    {
        $deadline = microtime(true) + self::TIMEOUT_SECONDS;
        do {
            usleep(20_000);
            // Inside a transaction PostgreSQL shows the same activity again and again.
            $this->connection->executeQuery('SELECT pg_stat_clear_snapshot()');
            $blocked = $this->connection->fetchOne(
                'SELECT count(*) FROM pg_stat_activity WHERE datname = current_database() AND cardinality(pg_blocking_pids(pid)) > 0',
            );
            if ($blocked === $expected) {
                return;
            }
        } while (microtime(true) < $deadline);

        self::fail(\sprintf('%d processes wait instead of %d: an operation does not take the lock.', $blocked, $expected));
    }

    private function assertVolume(string $confirmed, string $inActs): void
    {
        self::assertSame(['confirmed' => $confirmed, 'in_acts' => $inActs], $this->connection->fetchAssociative(
            <<<'SQL'
                SELECT
                    (SELECT trim_scale(COALESCE(SUM(qty), 0))::text FROM confirmed_work WHERE revoked_at IS NULL AND estimate_line_id = :line) AS confirmed,
                    (SELECT trim_scale(COALESCE(SUM(line.qty), 0))::text FROM act_line line JOIN act ON act.id = line.act_id
                        WHERE act.status <> 'cancelled' AND line.estimate_line_id = :line) AS in_acts
                SQL,
            ['line' => $this->estimate->lineId],
        ));
    }
}
