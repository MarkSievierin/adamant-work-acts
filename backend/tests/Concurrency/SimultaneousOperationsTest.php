<?php

declare(strict_types=1);

namespace App\Tests\Concurrency;

use App\Tests\CommittedEstimate;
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
        $this->connection->beginTransaction();
        $this->connection->executeQuery('SELECT id FROM estimate WHERE id = ? FOR UPDATE', [$this->estimate->estimateId]);

        foreach ([$first, $second] as $index => [$operation, $id]) {
            $this->processes[] = new OperationProcess($operation, $id, $this->estimate->lineId);
            $this->waitUntilBlocked($index + 1);
        }
        $this->connection->commit();

        return array_map(static fn (OperationProcess $process) => $process->result(), $this->processes);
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

        self::fail(\sprintf('%d processes wait for the estimate instead of %d: an operation does not take the lock.', $blocked, $expected));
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
