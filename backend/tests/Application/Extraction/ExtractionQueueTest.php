<?php

declare(strict_types=1);

namespace App\Tests\Application\Extraction;

use App\Application\Extraction\ExtractProposals;
use App\Application\Extraction\FailInterruptedRuns;
use App\Application\Extraction\QueueExtraction;
use App\Application\Volume\AddProposal;
use App\Enum\ExtractionRunStatus;
use App\Repository\ExtractionRunRepository;
use App\Rule\RuleCode;
use Doctrine\ORM\EntityManagerInterface;

final class ExtractionQueueTest extends ExtractionTestCase
{
    public function testTheStartOnlyQueuesARun(): void
    {
        $m03 = $this->pending('m03');

        $run = $this->queue();

        self::assertSame([], $this->model->requests);
        self::assertSame(['status' => 'queued', 'model' => null, 'started' => false, 'finished' => false], $this->state($run));
        $this->assertMessage($m03, 'pending', null, 0);
    }

    public function testARunIsRunningWhileTheModelAnswers(): void
    {
        $m03 = $this->pending('m03');
        $run = $this->queue();
        $meanwhile = null;
        $this->model->willAnswer(function () use ($m03, $run, &$meanwhile): string {
            $meanwhile = $this->state($run);

            return self::answer([$m03 => [self::work(1, 35)]]);
        });

        $this->service(ExtractProposals::class)($run);

        self::assertSame(['status' => 'running', 'model' => 'fake', 'started' => true, 'finished' => false], $meanwhile);
        self::assertSame(['status' => 'ok', 'model' => 'fake', 'started' => true, 'finished' => true], $this->state($run));
    }

    public function testASecondStartIsRefusedUntilTheRunIsFinished(): void
    {
        $m03 = $this->pending('m03');
        $run = $this->queue();
        $this->assertRefused(RuleCode::ExtractionActive, fn () => $this->queue());

        $this->model->willAnswer(function (): string {
            $this->assertRefused(RuleCode::ExtractionActive, fn () => $this->queue());

            return 'nonsense';
        });
        $this->service(ExtractProposals::class)($run);

        self::assertSame(1, $this->connection->fetchOne('SELECT count(*) FROM extraction_run'));
        $this->assertMessage($m03, 'failed', null, 0);
        self::assertNotSame($run, $this->queue());
    }

    public function testMessagesThatCameWhileTheRunWasQueuedAreSent(): void
    {
        $m03 = $this->pending('m03');
        $run = $this->queue();
        $m04 = $this->pending('m04');
        $this->model->willAnswer(self::answer([$m03 => [self::work(1, 35)], $m04 => [self::work(5, 12)]]));

        self::assertSame(2, $this->service(ExtractProposals::class)($run)->saved);
    }

    public function testEverythingIsProcessedWhileTheRunIsQueued(): void
    {
        $m02 = $this->pending('m02');
        $run = $this->queue();
        $this->service(AddProposal::class)($m02, $this->lineId(15), self::number('140'));

        $result = $this->service(ExtractProposals::class)($run);

        self::assertSame([], $this->model->requests);
        self::assertSame([$run, ExtractionRunStatus::Ok, 0], [$result->runId, $result->status, $result->saved]);
        $this->assertRun($run, 'ok', []);
        $this->assertMessage($m02, 'done', 'engineer', 1);
    }

    public function testAnInterruptedRunIsFailedAndCanBeStartedAgain(): void
    {
        $m03 = $this->pending('m03');
        $run = $this->interrupted();

        self::assertSame([$run], $this->service(FailInterruptedRuns::class)());

        self::assertSame(['status' => 'failed', 'model' => 'fake', 'started' => true, 'finished' => true], $this->state($run));
        self::assertStringContainsString('перервано', (string) $this->connection->fetchOne('SELECT error FROM extraction_run'));
        $this->assertRun($run, 'failed', []);
        $this->assertMessage($m03, 'pending', null, 0);

        $this->model->willAnswer(self::answer([$m03 => [self::work(1, 35)]]));
        self::assertSame(1, $this->extract()->saved);
    }

    /**
     * The name is a setting. A wrong one must give a failed run and not a worker that cannot start it.
     */
    public function testATooLongNameOfTheModelDoesNotBlockTheQueue(): void
    {
        $this->pending('m03');
        $run = $this->service(ExtractionRunRepository::class)->get($this->queue());

        $run->start(str_repeat('x', 100), new \DateTimeImmutable());
        $this->service(EntityManagerInterface::class)->flush();

        self::assertSame(str_repeat('x', 64), $this->state((int) $run->id)['model']);
    }

    public function testAQueuedRunIsNotInterrupted(): void
    {
        $this->pending('m03');
        $run = $this->queue();

        self::assertSame([], $this->service(FailInterruptedRuns::class)());

        self::assertSame('queued', $this->state($run)['status']);
    }

    /**
     * The worker dies while the model is answering.
     */
    private function interrupted(): int
    {
        $run = $this->queue();
        $this->model->willAnswer(static fn () => throw new \LogicException('The worker died'));
        try {
            $this->service(ExtractProposals::class)($run);
            self::fail('The run was not interrupted.');
        } catch (\LogicException) {
            self::assertSame('running', $this->state($run)['status']);
        }

        return $run;
    }

    private function queue(): int
    {
        $run = $this->service(QueueExtraction::class)($this->estimateId());
        self::assertNotNull($run);

        return $run;
    }

    /**
     * @return array<string, mixed>
     */
    private function state(int $run): array
    {
        $state = $this->connection->fetchAssociative('SELECT status, model, started_at IS NOT NULL AS started, finished_at IS NOT NULL AS finished FROM extraction_run WHERE id = ?', [$run]);
        self::assertIsArray($state);

        return $state;
    }
}
