<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Application\ReferenceData\LoadChatMembers;
use App\Enum\ProposalKind;
use App\Extraction\ModelUnavailable;
use PHPUnit\Framework\Attributes\DataProvider;

final class MessagesTest extends ApiTestCase
{
    public function testAMessageWithItsAuthor(): void
    {
        $this->service(LoadChatMembers::class)(self::taskFile('komanda.json'));
        $m03 = $this->pending('m03', text: 'І ще штробили 35 м по цеглі');
        $this->connection->executeStatement("UPDATE chat_message SET sent_at = '2026-11-30T15:42:00Z'");

        self::assertSame([
            'id' => $m03,
            'chat' => self::CHAT,
            'external_id' => 'm03',
            'author' => 'petro',
            'author_name' => 'Петро Коваль',
            'author_role' => 'бригадир',
            'sent_at' => '2026-11-30T17:42:00+02:00',
            'text' => 'І ще штробили 35 м по цеглі',
            'attachments' => [],
            'forwarded_from' => null,
            'forward_of' => null,
            'status' => 'pending',
            'processed_by' => null,
            'error' => null,
            'proposals' => [],
        ], $this->shownMessage('m03'));
    }

    public function testAnUnknownAuthor(): void
    {
        $this->pending('m03');

        $message = $this->shownMessage('m03');

        self::assertSame(['petro', null, null], [$message['author'], $message['author_name'], $message['author_role']]);
    }

    public function testTheOldestFirst(): void
    {
        $this->pending('m05');
        $this->pending('m03');

        self::assertSame(['m03', 'm05'], array_column($this->api('GET', '/messages'), 'external_id'));
    }

    public function testWorkReplacedByACorrection(): void
    {
        $m05 = $this->proposal('m05', line: 3, qty: '40');
        $this->confirm($m05);
        $m11 = $this->proposal('m11', ProposalKind::Correction, qty: '35', related: $m05);
        $this->confirm($m11);

        $original = $this->shownProposal('m05');
        $correction = $this->shownProposal('m11');

        self::assertSame(['confirmed', 'confirmed'], [$original['status'], $correction['status']]);
        self::assertNull($original['volume']);
        self::assertSame([
            'confirmed_work_id' => $this->connection->fetchOne('SELECT id FROM confirmed_work WHERE revoked_at IS NULL'),
            'line_id' => $this->lineId(3),
            'qty' => '35',
            'over_estimate_qty' => null,
        ], $correction['volume']);
        self::assertSame(['id' => $m05, 'message_id' => $this->message('m05'), 'external_id' => 'm05'], $correction['related']);
    }

    /**
     * What is shown must be what the confirmation without changes does.
     */
    #[DataProvider('provideLinesOfACorrection')]
    public function testLineOfACorrection(?int $named, ?int $confirmedOn, int $expected): void
    {
        $m05 = $this->proposal('m05', line: 3, qty: '40');
        $m11 = $this->proposal('m11', ProposalKind::Correction, line: $named, qty: '35', related: $m05);
        if (null !== $confirmedOn) {
            $this->confirm($m05, line: $confirmedOn);
        } else {
            $this->api('POST', "/proposals/$m05/reject", status: 204);
        }

        self::assertSame($this->lineId($expected), $this->shownProposal('m11')['confirm_line_id']);
        $this->api('POST', "/proposals/$m11/confirm", status: 204);
        $this->assertConfirmed($expected, '35');
    }

    /**
     * @return iterable<string, array{int|null, int|null, int}>
     */
    public static function provideLinesOfACorrection(): iterable
    {
        yield 'no line' => [null, 3, 3];
        yield 'no line, the original is rejected' => [null, null, 3];
        yield 'the engineer changed the line' => [null, 2, 2];
        yield 'the same line, the engineer changed it' => [3, 2, 2];
        yield 'another line' => [2, 3, 2];
    }

    public function testLineOfASecondCorrectionFollowsTheFirstOne(): void
    {
        $m05 = $this->proposal('m05', line: 3, qty: '40');
        $this->confirm($m05);
        $this->confirm($this->proposal('m11', ProposalKind::Correction, line: 2, qty: '35', related: $m05));
        $m12 = $this->proposal('m12', ProposalKind::Correction, qty: '36', related: $m05);

        self::assertSame($this->lineId(2), $this->shownProposal('m12')['confirm_line_id']);
        $this->api('POST', "/proposals/$m12/confirm", status: 204);
        $this->assertConfirmed(2, '36');
    }

    /**
     * A duplicate is counted on its own line: the line of the work that it repeats is not used.
     */
    public function testLineOfADuplicate(): void
    {
        $m12 = $this->proposal('m12', line: 9, qty: '1');
        $this->confirm($m12);
        $m13 = $this->proposal('m13', ProposalKind::Duplicate, qty: '1', related: $m12);

        self::assertNull($this->shownProposal('m13')['confirm_line_id']);
        $this->refused(422, 'incomplete', 'POST', "/proposals/$m13/confirm");
    }

    public function testOnlyAPendingProposalHasALineForConfirmation(): void
    {
        $m05 = $this->proposal('m05', line: 3, qty: '40');
        self::assertSame($this->lineId(3), $this->shownProposal('m05')['confirm_line_id']);

        $this->confirm($m05);

        self::assertNull($this->shownProposal('m05')['confirm_line_id']);
        self::assertSame($this->lineId(3), $this->shownProposal('m05')['line_id']);
    }

    public function testAnotherUnitIsMarked(): void
    {
        $original = $this->proposal('m01', line: 3, qty: '2', unit: 'м');
        $this->proposal('m02', line: 3, qty: '2', unit: 'бухта');
        $this->proposal('m03', line: 3, qty: '2');
        $this->proposal('m04', ProposalKind::Extra, qty: '2', description: 'Датчики', unit: 'шт');
        $this->proposal('m05', ProposalKind::Correction, qty: '3', related: $original, unit: 'бухта');

        $marks = [];
        foreach ($this->api('GET', '/messages') as $message) {
            $marks[$message['external_id']] = $message['proposals'][0]['unit_differs'];
        }

        self::assertSame(['m01' => false, 'm02' => true, 'm03' => false, 'm04' => false, 'm05' => true], $marks);
    }

    public function testTheUnitIsComparedWithTheLineThatWasConfirmed(): void
    {
        $m05 = $this->proposal('m05', line: 3, qty: '5', unit: 'м');

        $this->confirm($m05, line: 6);

        self::assertTrue($this->shownProposal('m05')['unit_differs'], 'Line 6 is counted in pieces.');
    }

    public function testAFailedMessageHasTheReasonOfTheLastRun(): void
    {
        $m03 = $this->pending('m03');
        $this->model->willAnswer(new ModelUnavailable('Немає мережі'));
        $this->extract();
        $this->model->willAnswer(self::answer([$m03 => [self::work(99, 35)]]));
        $reason = $this->extract()->failures[0]->reason;

        $message = $this->shownMessage('m03');

        self::assertSame(['failed', $reason], [$message['status'], $message['error']]);
        self::assertStringContainsString('99', $reason);

        // The old reason is not shown after the message is processed.
        $this->api('POST', "/messages/$m03/no-work", status: 204);
        self::assertNull($this->shownMessage('m03')['error']);
    }

    public function testKindsSourcesAndDecisions(): void
    {
        $this->extracted(
            'm13',
            ['approximate' => true, 'reason' => 'Так написано'] + self::work(9, 1),
            ['kind' => 'extra', 'description' => 'Інтернет-розетки', 'qty' => 4, 'unit' => 'шт'],
        );
        $extra = $this->proposalIds($this->message('m13'))[1];
        $work = $this->api('POST', "/proposals/$extra/accept-extra", status: 201)['id'];
        $added = $this->api('POST', '/messages/'.$this->message('m13').'/proposals', ['line_id' => $this->lineId(6), 'qty' => '2.5'], 201)['id'];

        [$first, $second, $third] = $this->shownMessage('m13')['proposals'];

        self::assertSame(
            ['work', $this->lineId(9), '1', true, 'Так написано', 'model', 'pending', null, null],
            [$first['kind'], $first['line_id'], $first['qty'], $first['approximate'], $first['reason'], $first['source'], $first['status'], $first['decided_at'], $first['related']],
        );
        self::assertSame(
            ['extra', 'Інтернет-розетки', 'шт', 'confirmed', null, $work],
            [$second['kind'], $second['description'], $second['unit'], $second['status'], $second['volume'], $second['extra_work_id']],
        );
        self::assertNotNull($second['decided_at']);
        self::assertSame([$added, 'engineer', '2.5'], [$third['id'], $third['source'], $third['qty']]);
    }

    public function testForwards(): void
    {
        $messages = array_column(json_decode(self::taskFile('povidomlennya.json'), true), null, 'id');
        $lost = ['id' => 'm21', 'forwarded_from' => ['author' => 'petro', 'sent_at' => '2026-10-01T08:00:00+03:00']] + $messages['m15'];
        $this->upload((string) json_encode([$messages['m05'], $messages['m15'], $lost]));

        $linked = $this->shownMessage('m15');
        self::assertSame(['id' => $this->message('m05'), 'external_id' => 'm05'], $linked['forward_of']);
        self::assertSame(['author' => 'petro', 'sent_at' => '2026-12-01T18:10:00+02:00'], $linked['forwarded_from']);
        self::assertSame(['done', 'import', []], [$linked['status'], $linked['processed_by'], $linked['proposals']]);

        $question = $this->shownProposal('m21');
        self::assertSame(['question', 'import'], [$question['kind'], $question['source']]);
    }

    public function testTheNumberOfQueriesDoesNotDependOnTheNumberOfMessages(): void
    {
        $this->proposal('m01', line: 3, qty: '1');
        $few = $this->countQueries();
        for ($i = 2; $i <= 30; ++$i) {
            $proposal = $this->proposal(\sprintf('m%02d', $i), line: 3, qty: '1');
            $this->confirm($proposal);
            $this->proposal(\sprintf('m%02d', $i), ProposalKind::Correction, qty: '2', related: $proposal);
            $this->pending(\sprintf('m%02d', $i + 30), status: 'failed');
        }

        self::assertGreaterThan(0, $few);
        self::assertSame($few, $this->countQueries());
    }

    private function countQueries(): int
    {
        $log = self::getContainer()->get('doctrine.debug_data_holder');
        $log->reset();
        $this->api('GET', '/messages');

        return \count($log->getData()['default'] ?? []);
    }
}
