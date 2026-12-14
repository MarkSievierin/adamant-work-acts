<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Application\Extraction\CreateExtractionRun;
use App\Extraction\ModelUnavailable;

final class NoWorkTest extends ApiTestCase
{
    public function testAFailedMessage(): void
    {
        $m07 = $this->pending('m07');
        $this->model->willAnswer(new ModelUnavailable('Немає мережі'));
        $this->extract();

        $this->api('POST', "/messages/$m07/no-work", status: 204);

        self::assertNull($this->service(CreateExtractionRun::class)($this->estimateId()));
        $this->assertMessage($m07, 'done', 'engineer', 1);
        $result = $this->shownProposal('m07');
        self::assertSame(['none', 'engineer'], [$result['kind'], $result['source']]);
        self::assertNotNull($result['reason']);
    }

    public function testAPendingMessage(): void
    {
        $m07 = $this->pending('m07');

        $this->api('POST', "/messages/$m07/no-work", status: 204);

        $this->assertMessage($m07, 'done', 'engineer', 1);
    }

    public function testAProcessedMessage(): void
    {
        $this->extracted('m05', self::work(3, 40), self::work(2, 60), self::work(5, 12));
        $m05 = $this->message('m05');

        $this->refused(409, 'already_processed', 'POST', "/messages/$m05/no-work");

        $this->assertMessage($m05, 'done', 'model', 3);
    }

    public function testADoubleClick(): void
    {
        $m07 = $this->pending('m07');
        $this->api('POST', "/messages/$m07/no-work", status: 204);

        $this->refused(409, 'already_processed', 'POST', "/messages/$m07/no-work");

        $this->assertMessage($m07, 'done', 'engineer', 1);
    }

    public function testMarkedDuringARun(): void
    {
        $m07 = $this->pending('m07');
        $this->model->willAnswer(function () use ($m07): string {
            $this->api('POST', "/messages/$m07/no-work", status: 204);

            return self::answer([$m07 => [self::work(3, 2)]]);
        });

        $result = $this->extract();

        self::assertSame(1, $result->skipped);
        $this->assertMessage($m07, 'done', 'engineer', 1);
        self::assertSame('none', $this->shownProposal('m07')['kind']);
    }

    public function testAWrongClick(): void
    {
        $m03 = $this->pending('m03');
        $this->api('POST', "/messages/$m03/no-work", status: 204);

        $added = $this->api('POST', "/messages/$m03/proposals", ['line_id' => $this->lineId(1), 'qty' => '35'], 201)['id'];
        $this->api('POST', "/proposals/$added/confirm", status: 204);

        $this->assertConfirmed(1, '35');
    }
}
