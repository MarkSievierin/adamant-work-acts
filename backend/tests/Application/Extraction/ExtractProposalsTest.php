<?php

declare(strict_types=1);

namespace App\Tests\Application\Extraction;

use App\Application\Extraction\ExtractProposals;
use App\Application\Volume\AddProposal;
use App\Enum\ExtractionRunStatus;
use App\Extraction\ModelUnavailable;
use App\Extraction\RequestedMessage;
use App\Repository\ChatMessageRepository;

final class ExtractProposalsTest extends ExtractionTestCase
{
    public function testProposalsAreSavedWithTheirSource(): void
    {
        $m02 = $this->pending('m02', text: 'Демонтаж старої проводки зробили, метрів 140 десь');
        $this->model->willAnswer(self::answer([$m02 => [
            ['kind' => 'work', 'line' => 15, 'qty' => 140, 'unit' => 'м', 'approximate' => true, 'reason' => 'Автор пише «десь»'],
        ]]));

        $result = $this->extract();

        self::assertSame([ExtractionRunStatus::Ok, null, 1, [], 0, 0], [$result->status, $result->error, $result->saved, $result->failures, $result->skipped, $result->notSent]);
        $this->assertMessage($m02, 'done', 'model', 1);
        $this->assertRun($result->runId, 'ok', [$m02 => 'saved']);
        self::assertEquals([
            'extraction_run_id' => $result->runId, 'kind' => 'work', 'estimate_line_id' => $this->lineId(15), 'qty' => '140.000', 'unit' => 'м',
            'approximate' => true, 'description' => null, 'reason' => 'Автор пише «десь»', 'related_proposal_id' => null, 'status' => 'pending',
        ], $this->connection->fetchAssociative('SELECT extraction_run_id, kind, estimate_line_id, qty, unit, approximate, description, reason, related_proposal_id, status FROM proposal'));
        $this->assertConfirmed(15, '0');
    }

    public function testTheModelGetsWhatItNeeds(): void
    {
        $this->connection->insert('chat_member', ['code' => 'petro', 'name' => 'Петро Коваль', 'role' => 'бригадир']);
        [$cable] = $this->extracted('m05', self::work(3, '40.5'));
        $this->confirm($cable);
        $m11 = $this->pending('m11', text: 'Вчора писав 40 м');
        $this->model->willAnswer(self::answer([$m11 => [self::correction('p'.$cable, 35)]]));

        $this->extract();

        $request = $this->model->requests[1];
        self::assertCount(15, $request->lines);
        self::assertSame([3, 'Прокладання кабелю 3×2,5 у штробі', 'м'], [$request->lines[2]->line, $request->lines[2]->name, $request->lines[2]->unit]);
        self::assertSame(['petro', 'Петро Коваль', 'бригадир'], array_values(get_object_vars($request->members[0])));
        self::assertEquals([new RequestedMessage($m11, self::CHAT, 'petro', '2026-12-01T08:11:00+02:00', 'Вчора писав 40 м', [])], $request->messages);
        self::assertCount(1, $request->context);
        self::assertSame('Текст', $request->context[0]->text);
        $known = $request->context[0]->proposals[0];
        self::assertSame(['p'.$cable, 'work', 'confirmed', 3, '40.5'], [$known->key, $known->kind->value, $known->status->value, $known->line, $known->qty]);
    }

    public function testMessagesAreReadAgain(): void
    {
        $m03 = $this->pending('m03');
        self::assertSame('Текст', $this->service(ChatMessageRepository::class)->get($m03)->text);
        $this->connection->update('chat_message', ['text' => 'Штробили 35 м'], ['id' => $m03]);
        $this->model->willAnswer(self::answer([$m03 => [self::work(1, 35)]]));

        $this->extract();

        self::assertSame('Штробили 35 м', $this->model->requests[0]->messages[0]->text);
    }

    public function testOneWrongMessageDoesNotStopTheOthers(): void
    {
        [$m02, $m03] = [$this->pending('m02'), $this->pending('m03')];
        $this->model->willAnswer(self::answer([$m02 => [self::work(15, 140)], $m03 => [self::work(99, 35)]]));

        $result = $this->extract();

        self::assertSame([1, 'm03'], [$result->saved, $result->failures[0]->externalId]);
        self::assertStringContainsString('99', $result->failures[0]->reason);
        $this->assertMessage($m02, 'done', 'model', 1);
        $this->assertMessage($m03, 'failed', null, 0);
        $this->assertRun($result->runId, 'partial', [$m02 => 'saved', $m03 => 'failed']);
        self::assertSame($result->failures[0]->reason, $this->connection->fetchOne('SELECT error FROM extraction_run_message WHERE chat_message_id = ?', [$m03]));
    }

    public function testOneOfThreeWorksIsWrong(): void
    {
        $m05 = $this->pending('m05');
        $this->model->willAnswer(self::answer([$m05 => [self::work(3, 40), self::work(2, 60), self::work(5, 0)]]));

        $result = $this->extract();

        $this->assertMessage($m05, 'failed', null, 0);
        $this->assertRun($result->runId, 'invalid', [$m05 => 'failed']);
    }

    public function testValueThatDoesNotFitIntoTheDatabase(): void
    {
        [$m02, $m03] = [$this->pending('m02'), $this->pending('m03')];
        $this->model->willAnswer(self::answer([$m02 => [self::work(15, 140)], $m03 => [self::work(1, '1000000000')]]));

        $result = $this->extract();

        $this->assertRun($result->runId, 'partial', [$m02 => 'saved', $m03 => 'failed']);
    }

    public function testOnlyUnfinishedMessagesAreSentAgain(): void
    {
        [$m02, $m07, $m08] = [$this->pending('m02'), $this->pending('m07'), $this->pending('m08')];
        $this->model->willAnswer(self::answer([$m02 => [self::work(15, 140)], $m07 => []]));
        self::assertSame(['m07', 'm08'], array_column($this->extract()->failures, 'externalId'));
        $m09 = $this->pending('m09');

        $none = [['kind' => 'none', 'reason' => 'Привезли матеріали']];
        $this->model->willAnswer(self::answer([$m07 => $none, $m08 => $none, $m09 => $none]));
        $this->extract();

        self::assertSame([$m07, $m08, $m09], $this->sentIds(1));
        $this->assertMessage($m02, 'done', 'model', 1);
        $this->assertMessage($m07, 'done', 'model', 1);
    }

    public function testNonsenseIsStored(): void
    {
        $m03 = $this->pending('m03');
        $this->model->willAnswer('Вибачте, це не JSON');

        $result = $this->extract();

        self::assertNotNull($result->error);
        $this->assertRun($result->runId, 'invalid', [$m03 => 'failed']);
        $this->assertMessage($m03, 'failed', null, 0);
        self::assertSame(['model' => 'fake', 'raw_response' => 'Вибачте, це не JSON', 'error' => $result->error], $this->connection->fetchAssociative('SELECT model, raw_response, error FROM extraction_run'));
    }

    public function testBrokenBytesOfTheAnswerAreStored(): void
    {
        $this->pending('m03');
        $this->model->willAnswer("{\"messages\": \"Щит\xD0\0\"}");

        $result = $this->extract();

        self::assertSame(ExtractionRunStatus::Invalid, $result->status);
        self::assertSame('{"messages": "Щит\xD0\x00"}', $this->connection->fetchOne('SELECT raw_response FROM extraction_run'));
        self::assertStringContainsString('\xNN', (string) $result->error);
    }

    public function testModelIsUnavailableAndThenWorks(): void
    {
        [$m02, $m03] = [$this->pending('m02'), $this->pending('m03')];
        $this->model->willAnswer(new ModelUnavailable("Модель не відповіла вчасно\0"));

        $failed = $this->extract();

        self::assertSame('Модель не відповіла вчасно\x00', $failed->error);
        $this->assertMessage($m02, 'failed', null, 0);

        $this->model->willAnswer(self::answer([$m02 => [self::work(15, 140)], $m03 => [self::work(1, 35)]]));
        $this->assertRun($this->extract()->runId, 'ok', [$m02 => 'saved', $m03 => 'saved']);
        $this->assertRun($failed->runId, 'failed', [$m02 => 'failed', $m03 => 'failed']);
        self::assertNull($this->connection->fetchOne('SELECT raw_response FROM extraction_run WHERE id = ?', [$failed->runId]));
    }

    public function testErrorInTheCodeIsNotHidden(): void
    {
        $this->pending('m03');
        $this->model->willAnswer(static fn () => throw new \LogicException('A bug'));

        $this->expectExceptionMessage('A bug');

        $this->extract();
    }

    public function testNothingToExtract(): void
    {
        $this->message('m03');

        self::assertNull($this->service(ExtractProposals::class)($this->estimateId()));

        self::assertSame([], $this->model->requests);
        self::assertSame(0, $this->connection->fetchOne('SELECT count(*) FROM extraction_run'));
    }

    public function testTheSameIdInTwoChats(): void
    {
        [$first, $second] = [$this->pending('m03'), $this->pending('m03', 'Склад')];
        $this->model->willAnswer(self::answer([$second => [self::work(5, 12)], $first => [self::work(1, 35)]]));

        $this->extract();

        self::assertEquals([$first => '35.000', $second => '12.000'], $this->connection->fetchAllKeyValue('SELECT chat_message_id, qty FROM proposal'));
    }

    public function testResultOfAMessageThatWasNotSent(): void
    {
        $done = $this->message('m01');
        $m03 = $this->pending('m03');
        $this->model->willAnswer(self::answer([$m03 => [self::work(1, 35)], $done => [self::work(1, 35)]]));

        $result = $this->extract();

        self::assertSame(ExtractionRunStatus::Ok, $result->status);
        self::assertStringContainsString('1', (string) $result->error);
        $this->assertMessage($done, 'done', 'model', 0);
    }

    public function testEngineerProcessesTheOnlyMessageMeanwhile(): void
    {
        $m03 = $this->pending('m03');
        $this->model->willAnswer(function () use ($m03): string {
            $this->addByHand($m03);

            return self::answer([$m03 => [self::work(1, 35)]]);
        });

        $result = $this->extract();

        self::assertSame(1, $result->skipped);
        $this->assertRun($result->runId, 'ok', [$m03 => 'skipped']);
        $this->assertMessage($m03, 'done', 'engineer', 1);
    }

    public function testNonsenseAboutAProcessedMessage(): void
    {
        $m03 = $this->pending('m03');
        $this->model->willAnswer(function () use ($m03): string {
            $this->addByHand($m03);

            return 'nonsense';
        });

        $this->assertRun($this->extract()->runId, 'invalid', [$m03 => 'skipped']);
        $this->assertMessage($m03, 'done', 'engineer', 1);
    }

    public function testFailureAfterASuccessOfAnotherRun(): void
    {
        $m02 = $this->pending('m02');
        $this->model->willAnswer(function (): string {
            $this->extract();

            throw new ModelUnavailable('Немає мережі');
        });
        $this->model->willAnswer(self::answer([$m02 => [self::work(15, 140)]]));

        $this->assertRun($this->extract()->runId, 'failed', [$m02 => 'skipped']);
        $this->assertMessage($m02, 'done', 'model', 1);
    }

    public function testOnlyTheRestCountsWhenAPartWasProcessedMeanwhile(): void
    {
        [$m02, $m03] = [$this->pending('m02'), $this->pending('m03')];
        $this->model->willAnswer(function () use ($m02, $m03): string {
            $this->addByHand($m02);

            return self::answer([$m02 => [self::work(15, 140)], $m03 => []]);
        });

        $this->assertRun($this->extract()->runId, 'invalid', [$m02 => 'skipped', $m03 => 'failed']);
    }

    public function testOneRunTakesTheOldestMessages(): void
    {
        $numbers = range(30, 1);
        $ids = array_combine($numbers, array_map(fn (int $number) => $this->pending(\sprintf('m%02d', $number), status: 0 === $number % 2 ? 'failed' : 'pending'), $numbers));
        $this->model->willAnswer(new ModelUnavailable('Немає мережі'));

        $result = $this->extract();

        self::assertSame(5, $result->notSent);
        self::assertSame(array_map(static fn (int $number) => $ids[$number], range(1, 25)), $this->sentIds(0));
    }

    public function testContextIsTheLatestHundredProcessedMessages(): void
    {
        $numbers = range(102, 1);
        $processed = array_combine($numbers, array_map(fn (int $number) => $this->pending(\sprintf('m%02d', $number)), $numbers));
        $this->connection->executeStatement("UPDATE chat_message SET extraction_status = 'done', processed_by = 'model'");
        // A linked forward repeats the text of its original, so it would only take a place.
        $this->connection->update('chat_message', ['forward_of_message_id' => $processed[50]], ['id' => $processed[60]]);
        $this->pending('m103');
        $this->model->willAnswer(new ModelUnavailable('Немає мережі'));

        $this->extract();

        $expected = array_values(array_diff(range(2, 102), [60]));
        self::assertSame(array_map(static fn (int $number) => $processed[$number], $expected), array_column($this->model->requests[0]->context, 'message'));
    }

    public function testMessagesOfAnotherEstimateAreNotSent(): void
    {
        $m03 = $this->pending('m03');
        $this->connection->insert('estimate', ['object_name' => 'Інший', 'currency' => 'UAH', 'vat_rate' => '0.20']);

        self::assertNull($this->service(ExtractProposals::class)($this->estimateId()));
        $this->assertMessage($m03, 'pending', null, 0);
    }

    private function addByHand(int $message): void
    {
        $this->service(AddProposal::class)($message, $this->lineId(1), self::number('35'));
    }

    /**
     * @return list<int>
     */
    private function sentIds(int $request): array
    {
        return array_column($this->model->requests[$request]->messages, 'message');
    }
}
