<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Application\Extraction\ExtractProposals;
use App\Extraction\ModelUnavailable;

final class ExtractionRunsTest extends ApiTestCase
{
    public function testARunFromTheStartToTheEnd(): void
    {
        $m03 = $this->pending('m03');

        $id = $this->api('POST', '/extraction-runs', status: 202)['id'];

        self::assertSame([], $this->model->requests);
        $list = $this->api('GET', '/extraction-runs');
        self::assertSame(1, $list['not_processed']);
        $run = $list['runs'][0];
        self::assertIsString($run['created_at']);
        unset($run['created_at']);
        self::assertSame([
            'id' => $id, 'status' => 'queued', 'model' => null, 'started_at' => null, 'finished_at' => null,
            'error' => null, 'saved' => 0, 'failed' => 0, 'skipped' => 0,
        ], $run);

        $this->refused(409, 'extraction_active', 'POST', '/extraction-runs');
        self::assertCount(1, $this->api('GET', '/extraction-runs')['runs']);

        $this->model->willAnswer(function () use ($m03, $id): string {
            $running = $this->api('GET', '/extraction-runs')['runs'][0];
            self::assertSame([$id, 'running', 'fake', null], [$running['id'], $running['status'], $running['model'], $running['finished_at']]);
            self::assertNotNull($running['started_at']);

            return self::answer([$m03 => [self::work(1, 35)]]);
        });
        $this->service(ExtractProposals::class)($id);

        $list = $this->api('GET', '/extraction-runs');
        self::assertSame([0, 'ok', 1], [$list['not_processed'], $list['runs'][0]['status'], $list['runs'][0]['saved']]);
        self::assertNotNull($list['runs'][0]['finished_at']);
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
