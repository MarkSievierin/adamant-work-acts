<?php

declare(strict_types=1);

namespace App\Tests\Application\Extraction;

use App\Application\Extraction\CreateExtractionRun;
use App\Application\Volume\AddProposal;
use App\Extraction\ModelUnavailable;
use App\Rule\RuleCode;

final class ManualEntryTest extends ExtractionTestCase
{
    public function testMessageAddedByHandIsNotSentAgain(): void
    {
        $m03 = $this->pending('m03');
        $this->model->willAnswer(new ModelUnavailable('Немає мережі'));
        $this->extract();

        $this->add($m03, 1, '35');

        self::assertNull($this->service(CreateExtractionRun::class)($this->estimateId()));
        self::assertCount(1, $this->model->requests);
        $this->assertMessage($m03, 'done', 'engineer', 1);
    }

    public function testPendingMessageIsClosedToo(): void
    {
        $m03 = $this->pending('m03');

        $this->add($m03, 1, '35');

        $this->assertMessage($m03, 'done', 'engineer', 1);
    }

    public function testSourceStaysWhenTheModelMissedOneWork(): void
    {
        [$first] = $this->extracted('m05', self::work(3, 40));
        $m05 = (int) $this->connection->fetchOne('SELECT chat_message_id FROM proposal WHERE id = ?', [$first]);

        $added = $this->add($m05, 5, '12');

        $this->assertMessage($m05, 'done', 'model', 2);
        self::assertNull($this->connection->fetchOne('SELECT extraction_run_id FROM proposal WHERE id = ?', [$added]));
    }

    public function testRefusedProposalDoesNotCloseTheMessage(): void
    {
        $m03 = $this->pending('m03');

        $this->assertRefused(RuleCode::NotFound, fn () => $this->service(AddProposal::class)($m03, 2_000_000_000, self::number('35')));

        $this->assertMessage($m03, 'pending', null, 0);
    }

    public function testUnknownMessage(): void
    {
        $this->assertRefused(RuleCode::NotFound, fn () => $this->add(2_000_000_000, 1, '35'));
    }

    private function add(int $message, int $line, string $qty): int
    {
        return $this->service(AddProposal::class)($message, $this->lineId($line), self::number($qty));
    }
}
