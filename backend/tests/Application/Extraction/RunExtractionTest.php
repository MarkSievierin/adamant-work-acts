<?php

declare(strict_types=1);

namespace App\Tests\Application\Extraction;

use App\Application\Extraction\CreateExtractionRun;
use App\Application\Extraction\ExtractProposals;
use App\Application\Extraction\RunExtraction;
use App\Application\Volume\AddProposal;
use App\Enum\ExtractionRunStatus;
use App\Repository\ExtractionRunRepository;
use App\Rule\RuleCode;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManagerInterface;

final class RunExtractionTest extends ExtractionTestCase
{
    public function testARunIsRunningWhileTheModelAnswers(): void
    {
        $m03 = $this->pending('m03');
        $meanwhile = null;
        $this->model->willAnswer(function () use ($m03, &$meanwhile): string {
            $meanwhile = $this->states();

            return self::answer([$m03 => [self::work(1, 35)]]);
        });

        $this->extract();

        self::assertSame([['status' => 'running', 'model' => 'fake', 'started' => true, 'finished' => false]], $meanwhile);
        self::assertSame([['status' => 'ok', 'model' => 'fake', 'started' => true, 'finished' => true]], $this->states());
    }

    public function testNothingToExtract(): void
    {
        self::assertNull($this->service(RunExtraction::class)($this->estimateId()));

        self::assertSame([], $this->states());
        $this->assertNobodyWorks();
    }

    public function testTheLockIsHeldOnlyDuringTheExtraction(): void
    {
        $this->pending('m03');
        $free = null;
        $this->model->willAnswer(function () use (&$free): string {
            $free = $this->lockIsFree();

            return 'nonsense';
        });

        $this->extract();

        self::assertFalse($free);
        $this->assertNobodyWorks();
    }

    public function testAnInterruptedRunIsFailedByTheNextStart(): void
    {
        $m03 = $this->pending('m03');
        $this->interrupt();
        self::assertSame('running', $this->states()[0]['status']);
        $this->assertMessage($m03, 'pending', null, 0);

        $this->model->willAnswer(self::answer([$m03 => [self::work(1, 35)]]));
        self::assertSame(1, $this->extract()->saved);

        self::assertSame(['failed', 'ok'], array_column($this->states(), 'status'));
        self::assertStringContainsString('перервано', (string) $this->connection->fetchOne("SELECT error FROM extraction_run WHERE status = 'failed'"));
        $this->assertMessage($m03, 'done', 'model', 1);
    }

    /**
     * The server is alive, so the engineer must not see a run that goes on forever.
     */
    public function testAnUnexpectedErrorClosesTheRun(): void
    {
        $m03 = $this->pending('m03');
        $this->model->willAnswer(static fn () => throw new \LogicException('A bug'));

        try {
            $this->extract();
            self::fail('The error is lost.');
        } catch (\LogicException $error) {
            self::assertSame('A bug', $error->getMessage());
        }

        self::assertSame([['status' => 'failed', 'model' => 'fake', 'started' => true, 'finished' => true]], $this->states());
        $this->assertMessage($m03, 'pending', null, 0);
        $this->assertNobodyWorks();
    }

    /**
     * Doctrine closes its entity manager after a failed flush.
     */
    public function testAnErrorOfTheDatabaseClosesTheRun(): void
    {
        $this->pending('m03');
        $this->model->willAnswer(function (): string {
            $this->service(EntityManagerInterface::class)->close();

            throw new \LogicException('A failed flush');
        });

        try {
            $this->extract();
            self::fail('The error is lost.');
        } catch (\LogicException) {
            self::assertSame(['failed'], array_column($this->states(), 'status'));
        }
    }

    public function testTheStartOfTheServerClosesAnInterruptedRun(): void
    {
        $this->pending('m03');
        $this->interrupt();

        self::assertCount(1, $this->service(RunExtraction::class)->closeInterrupted());

        self::assertSame(['failed'], array_column($this->states(), 'status'));
        $this->assertNobodyWorks();
    }

    public function testARunThatSomebodyWorksOnIsNotClosed(): void
    {
        $this->pending('m03');
        $this->interrupt();
        $other = DriverManager::getConnection($this->connection->getParams());
        $other->executeQuery('SELECT pg_advisory_lock(?)', [RunExtraction::LOCK]);

        try {
            self::assertSame([], $this->service(RunExtraction::class)->closeInterrupted());
        } finally {
            $other->close();
        }

        self::assertSame(['running'], array_column($this->states(), 'status'));
    }

    /**
     * The engineer has added everything by hand after the interruption, so there is no new run.
     */
    public function testAnInterruptedRunIsFailedEvenWhenNothingIsLeft(): void
    {
        $m02 = $this->pending('m02');
        $this->interrupt();
        $this->service(AddProposal::class)($m02, $this->lineId(15), self::number('140'));

        self::assertNull($this->service(RunExtraction::class)($this->estimateId()));

        self::assertSame(['failed'], array_column($this->states(), 'status'));
    }

    /**
     * The main branch or a crash between the two steps can leave it.
     */
    public function testARunThatWasLeftQueuedIsDone(): void
    {
        $m03 = $this->pending('m03');
        $run = $this->create();
        $this->model->willAnswer(self::answer([$m03 => [self::work(1, 35)]]));

        self::assertSame([$run, 1], [$this->extract()->runId, \count($this->states())]);
    }

    public function testEverythingIsProcessedBeforeTheRunIsStarted(): void
    {
        $m02 = $this->pending('m02');
        $run = $this->create();
        $this->service(AddProposal::class)($m02, $this->lineId(15), self::number('140'));

        $result = $this->service(ExtractProposals::class)($run);

        self::assertSame([], $this->model->requests);
        self::assertSame([$run, ExtractionRunStatus::Ok, 0], [$result->runId, $result->status, $result->saved]);
        $this->assertRun($run, 'ok', []);
        $this->assertMessage($m02, 'done', 'engineer', 1);
    }

    public function testASecondRunIsNotCreated(): void
    {
        $this->pending('m03');
        $this->create();

        $this->assertRefused(RuleCode::ExtractionActive, fn () => $this->create());
    }

    /**
     * The name is a setting. A wrong one must give a failed run and not a run that nobody can start.
     */
    public function testATooLongNameOfTheModelDoesNotBlockTheNextRuns(): void
    {
        $this->pending('m03');
        $run = $this->service(ExtractionRunRepository::class)->get($this->create());

        $run->start(str_repeat('x', 100), new \DateTimeImmutable());
        $this->service(EntityManagerInterface::class)->flush();

        self::assertSame(str_repeat('x', 64), $this->states()[0]['model']);
    }

    /**
     * The process of the request has died: its run is left, and its lock is free.
     */
    private function interrupt(): void
    {
        $this->service(ExtractionRunRepository::class)->get($this->create())->start('fake', new \DateTimeImmutable());
        $this->service(EntityManagerInterface::class)->flush();
    }

    private function create(): int
    {
        $run = $this->service(CreateExtractionRun::class)($this->estimateId());
        self::assertNotNull($run);

        return $run;
    }

    private function assertNobodyWorks(): void
    {
        self::assertTrue($this->lockIsFree());
    }

    private function lockIsFree(): bool
    {
        // Its own connection: PostgreSQL gives the same lock to its owner again.
        $other = DriverManager::getConnection($this->connection->getParams());
        $free = true === $other->fetchOne('SELECT pg_try_advisory_lock(?)', [RunExtraction::LOCK]);
        $other->close();

        return $free;
    }

    /**
     * @return list<array<string, mixed>> the oldest run first
     */
    private function states(): array
    {
        return $this->connection->fetchAllAssociative('SELECT status, model, started_at IS NOT NULL AS started, finished_at IS NOT NULL AS finished FROM extraction_run ORDER BY id');
    }
}
