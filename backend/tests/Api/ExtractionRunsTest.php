<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Application\Extraction\RunExtraction;
use App\Extraction\ModelUnavailable;
use Doctrine\DBAL\DriverManager;

final class ExtractionRunsTest extends ApiTestCase
{
    public function testARunFromTheStartToTheEnd(): void
    {
        $m03 = $this->pending('m03');
        $meanwhile = [];
        $this->model->willAnswer(function () use ($m03, &$meanwhile): string {
            $meanwhile = $this->api('GET', '/extraction-runs');

            return self::answer([$m03 => [self::work(1, 35)]]);
        });

        $id = $this->api('POST', '/extraction-runs')['id'];

        self::assertSame([1, 1], [$meanwhile['not_processed'], \count($meanwhile['runs'])]);
        $running = $meanwhile['runs'][0];
        self::assertIsString($running['created_at']);
        self::assertIsString($running['started_at']);
        self::assertSame([
            'id' => $id, 'status' => 'running', 'model' => 'fake', 'finished_at' => null,
            'error' => null, 'saved' => 0, 'failed' => 0, 'skipped' => 0,
        ], array_diff_key($running, ['created_at' => 0, 'started_at' => 0]));

        $list = $this->api('GET', '/extraction-runs');
        self::assertSame([0, 'ok', 1], [$list['not_processed'], $list['runs'][0]['status'], $list['runs'][0]['saved']]);
        self::assertNotNull($list['runs'][0]['finished_at']);
    }

    /**
     * Another request works on the run: it holds the lock on its own connection.
     */
    public function testTheExtractionIsAlreadyActive(): void
    {
        $this->pending('m03');
        $other = DriverManager::getConnection($this->connection->getParams());
        $other->executeQuery('SELECT pg_advisory_lock(?)', [RunExtraction::LOCK]);

        try {
            $this->refused(409, 'extraction_active', 'POST', '/extraction-runs');
        } finally {
            $other->close();
        }

        self::assertSame([], $this->api('GET', '/extraction-runs')['runs']);
        self::assertSame([], $this->model->requests);
    }

    /**
     * The usual limit of the web server is shorter than an answer of the model.
     */
    public function testTheRequestHasTimeForTheModel(): void
    {
        $this->pending('m03');
        $limit = null;
        $this->model->willAnswer(static function () use (&$limit): string {
            $limit = (int) \ini_get('max_execution_time');

            return '{"messages": []}';
        });

        try {
            $this->api('POST', '/extraction-runs');
        } finally {
            set_time_limit(0);
        }

        self::assertGreaterThan(300, $limit);
    }

    public function testNothingToExtract(): void
    {
        self::assertSame(['id' => null], $this->api('POST', '/extraction-runs'));
        self::assertSame(['not_processed' => 0, 'runs' => []], $this->api('GET', '/extraction-runs'));
    }

    public function testAPartialRun(): void
    {
        $answer = [];
        for ($i = 1; $i <= 19; ++$i) {
            $answer[$this->pending(\sprintf('m%02d', $i))] = [self::work(3 === $i ? 99 : 1, 1)];
        }
        $this->model->willAnswer(self::answer($answer));
        $id = $this->extract()->runId;

        $list = $this->api('GET', '/extraction-runs');
        $listed = $list['runs'][0];
        self::assertSame(['partial', 18, 1, 0], [$listed['status'], $listed['saved'], $listed['failed'], $listed['skipped']]);
        self::assertSame(1, $list['not_processed']);

        $run = $this->api('GET', "/extraction-runs/$id");
        self::assertSame($listed, array_diff_key($run, ['messages' => 0]));
        self::assertCount(19, $run['messages']);
        $m03 = $run['messages'][2];
        self::assertSame(['id' => $this->message('m03'), 'chat' => self::CHAT, 'external_id' => 'm03', 'outcome' => 'failed'], array_diff_key($m03, ['error' => 0]));
        self::assertStringContainsString('99', $m03['error']);
    }

    public function testAFailedRun(): void
    {
        $this->pending('m03');
        $this->model->willAnswer(new ModelUnavailable('Немає мережі'));
        $this->extract();

        $run = $this->api('GET', '/extraction-runs')['runs'][0];

        self::assertSame(['failed', 'Немає мережі', 0, 1], [$run['status'], $run['error'], $run['saved'], $run['failed']]);
    }

    public function testTheNewestFiftyRuns(): void
    {
        for ($i = 1; $i <= 51; ++$i) {
            $this->connection->insert('extraction_run', [
                'estimate_id' => $this->estimateId(), 'status' => 'failed', 'model' => 'fake', 'error' => "Розбір $i",
                'created_at' => '2026-12-07T18:00:00+02:00', 'started_at' => '2026-12-07T18:00:00+02:00', 'finished_at' => '2026-12-07T18:00:00+02:00',
            ]);
        }

        $runs = $this->api('GET', '/extraction-runs')['runs'];

        self::assertCount(50, $runs);
        self::assertSame(['Розбір 51', 'Розбір 2'], [$runs[0]['error'], $runs[49]['error']]);
    }
}
