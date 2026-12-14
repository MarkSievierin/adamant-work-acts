<?php

declare(strict_types=1);

namespace App\Tests\Application\Chat;

use App\Application\Chat\CountedForward;
use App\Application\Chat\ImportChat;
use App\Application\Chat\ImportResult;
use App\Application\Volume\AddProposal;
use App\Application\Volume\RejectProposal;
use App\Number\Decimal;
use App\Rule\RuleCode;
use App\Tests\Application\Volume\VolumeTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class ImportChatTest extends VolumeTestCase
{
    public function testTheChatOfTheTaskIsImportedOnce(): void
    {
        $file = (string) file_get_contents(__DIR__.'/../../../data/povidomlennya.json');

        self::assertCounts(['new' => 20, 'skipped' => 0, 'conflicts' => 0, 'forwards' => 1, 'lost' => 0], $this->importFile($file));
        $before = $this->connection->fetchAllAssociative('SELECT * FROM chat_message ORDER BY id');
        self::assertCounts(['new' => 0, 'skipped' => 20, 'conflicts' => 0, 'forwards' => 0, 'lost' => 0], $this->importFile($file));

        self::assertCount(20, $before);
        self::assertSame($before, $this->connection->fetchAllAssociative('SELECT * FROM chat_message ORDER BY id'));
        $this->assertQuestions(0);
        self::assertSame(['done' => 1, 'pending' => 19], $this->connection->fetchAllKeyValue('SELECT extraction_status, count(*) FROM chat_message GROUP BY 1 ORDER BY 1'));
    }

    public function testForwardIsADuplicateWithoutTheModel(): void
    {
        $this->import(self::m05(), self::m15());

        $this->assertLinked('m15', 'm05');
        self::assertSame(['extraction_status' => 'done', 'processed_by' => 'import'], $this->statusOf('m15'));
        self::assertSame(['extraction_status' => 'pending', 'processed_by' => null], $this->statusOf('m05'));
        $this->assertQuestions(0);
    }

    public function testOriginalComesAfterTheForward(): void
    {
        self::assertCounts(['new' => 2, 'forwards' => 1, 'lost' => 0], $this->import(self::m15(), self::m05()));

        $this->assertLinked('m15', 'm05');
        $this->assertQuestions(0);
    }

    public function testForwardFromAnotherChat(): void
    {
        $this->import(self::m05(['chat' => 'Склад']), self::m15());

        $this->assertLinked('m15', 'm05');
    }

    public function testOriginalWasNeverImported(): void
    {
        self::assertCounts(['new' => 1, 'forwards' => 0, 'lost' => 1], $this->import(self::m15()));

        $this->assertLinked('m15', null);
        self::assertSame(['extraction_status' => 'done', 'processed_by' => 'import'], $this->statusOf('m15'));
        $question = $this->connection->fetchAssociative('SELECT kind, status, extraction_run_id, qty, description FROM proposal');
        self::assertIsArray($question);
        $text = array_pop($question);
        self::assertSame(['question', 'pending', null, null], array_values($question));
        self::assertIsString($text);
        self::assertStringContainsString('petro', $text);
        self::assertStringContainsString('01.12.2026 18:10', $text);
        $this->assertConfirmed(3, '0');
    }

    /**
     * @param array<string, mixed> ...$candidates
     */
    #[DataProvider('provideUnclearOriginals')]
    public function testUnclearOriginalIsAQuestion(array ...$candidates): void
    {
        $this->import(...$candidates);

        self::assertCounts(['new' => 1, 'forwards' => 0, 'lost' => 1], $this->import(self::m15()));

        $this->assertLinked('m15', null);
        self::assertSame(1, $this->connection->fetchOne(
            "SELECT count(*) FROM proposal JOIN chat_message message ON message.id = chat_message_id WHERE kind = 'question' AND external_id = 'm15'",
        ));
    }

    /**
     * @return iterable<string, list<array<string, mixed>>>
     */
    public static function provideUnclearOriginals(): iterable
    {
        yield 'another text' => [self::m05(['text' => 'Протягнули 40 м кабелю'])];
        yield 'another author' => [self::m05(['author' => 'ivan'])];
        yield 'another time' => [self::m05(['sent_at' => '2026-12-01T18:10:01+02:00'])];
        yield 'two equal originals' => [self::m05(), self::m05(['id' => 'm05b'])];
        yield 'a forward is not an original' => [self::m05(['forwarded_from' => ['author' => 'ivan', 'sent_at' => '2026-11-01T10:00:00+02:00']])];
    }

    public function testMessagesOfAnotherEstimateAreNotKnown(): void
    {
        $first = $this->estimateId();
        $this->import(self::m05());
        $this->connection->insert('estimate', ['object_name' => 'Other', 'currency' => 'UAH', 'vat_rate' => '0.20']);
        self::assertNotSame($first, $this->estimateId());

        self::assertCounts(['new' => 1, 'skipped' => 0, 'conflicts' => 0], $this->import(self::m05()));
    }

    public function testOriginalOfAnotherEstimateIsNotUsed(): void
    {
        $first = $this->estimateId();
        $this->connection->insert('estimate', ['object_name' => 'Other', 'currency' => 'UAH', 'vat_rate' => '0.20']);
        $this->service(ImportChat::class)($this->estimateId(), 'chat.json', self::json(self::m05()));

        $result = $this->service(ImportChat::class)($first, 'chat.json', self::json(self::m15()));

        self::assertCounts(['new' => 1, 'forwards' => 0, 'lost' => 1], $result);
    }

    public function testLateOriginalIsLinkedAndTheQuestionStays(): void
    {
        $this->import(self::m15());

        $result = $this->import(self::m05());

        self::assertCounts(['new' => 1, 'forwards' => 0, 'lost' => 0], $result);
        $this->assertLinked('m15', 'm05');
        $this->assertQuestions(1);
        self::assertSame([], $result->countedForwards);
    }

    public function testLateOriginalOfACountedForwardIsReported(): void
    {
        $this->import(self::m15());
        $this->confirm($this->question(), line: 3, qty: '40');
        $this->confirm($this->addByHand('m15', line: 2, qty: '60'));

        $result = $this->import(self::m05());

        self::assertCounts(['new' => 1, 'conflicts' => 0], $result);
        $this->assertLinked('m15', 'm05');
        self::assertSame(
            [['m05', 'm15', 2, '60', 'м'], ['m05', 'm15', 3, '40', 'м']],
            array_map(
                static fn (CountedForward $warning) => [$warning->original, $warning->forward, $warning->lineNo, Decimal::format($warning->qty), $warning->unit],
                $result->countedForwards,
            ),
        );
        self::assertSame([], $this->import(self::m05())->countedForwards);
    }

    public function testTwoForwardsOfAnUnknownOriginal(): void
    {
        $this->import(self::m15(), ['id' => 'm16', 'sent_at' => '2026-12-05T10:00:00+02:00'] + self::m15());
        $this->confirm($this->question('m15'), line: 3, qty: '40');

        $violation = $this->assertRefused(RuleCode::ForwardCounted, fn () => $this->confirm($this->question('m16'), line: 3, qty: '40'));

        self::assertSame('m15', $violation->details['message']);
        $this->assertConfirmed(3, '40');
    }

    public function testTwoForwardsWithoutATextOfAnUnknownOriginal(): void
    {
        $this->import(['text' => null] + self::m15(), ['id' => 'm16', 'text' => null] + self::m15());
        $this->confirm($this->question('m15'), line: 3, qty: '40');

        $this->assertRefused(RuleCode::ForwardCounted, fn () => $this->confirm($this->question('m16'), line: 3, qty: '40'));
    }

    /**
     * The same words on another day are other work.
     *
     * @param array{author: string, sent_at: string} $source
     */
    #[DataProvider('provideOtherSources')]
    public function testForwardsOfDifferentMessagesWithOneText(array $source): void
    {
        $this->import(self::m15(), ['id' => 'm16', 'forwarded_from' => $source] + self::m15());

        $this->confirm($this->question('m15'), line: 3, qty: '40');
        // Not a copy. It is still asked about, as any question on a counted line.
        $this->assertRefused(RuleCode::LineCounted, fn () => $this->confirm($this->question('m16'), line: 3, qty: '40'));
        $this->confirm($this->question('m16'), line: 3, qty: '40', separateWork: true);

        $this->assertConfirmed(3, '80');
    }

    public function testForwardOfOneOfTwoEqualMessages(): void
    {
        $this->import(self::m05(), self::m05(['id' => 'm06']), self::m15());
        $this->confirm($this->addByHand('m05', line: 3, qty: '40'));

        $this->assertRefused(RuleCode::ForwardCounted, fn () => $this->confirm($this->question('m15'), line: 3, qty: '40'));
        // Two messages that are not forwards are two reports.
        $this->confirm($this->addByHand('m06', line: 3, qty: '40'));

        $this->assertConfirmed(3, '80');
    }

    public function testForwardMarkAppearsLater(): void
    {
        $forward = self::m15();
        $this->import(self::m05(), ['forwarded_from' => null] + $forward);

        $result = $this->import($forward);

        self::assertCounts(['new' => 0, 'skipped' => 0, 'conflicts' => 1], $result);
        self::assertNull($result->conflicts[0]->storedForwardedFrom);
        $this->assertLinked('m15', null);
    }

    /**
     * @param array{author: string, sent_at: string} $source
     */
    #[DataProvider('provideOtherSources')]
    public function testAnotherSourceOfAForwardIsAConflict(array $source): void
    {
        $this->import(self::m15());

        self::assertCounts(['skipped' => 0, 'conflicts' => 1], $this->import(['forwarded_from' => $source] + self::m15()));
    }

    /**
     * @return iterable<string, array{array{author: string, sent_at: string}}>
     */
    public static function provideOtherSources(): iterable
    {
        yield 'author' => [['author' => 'ivan', 'sent_at' => '2026-12-01T18:10:00+02:00']];
        yield 'time' => [['author' => 'petro', 'sent_at' => '2026-12-01T18:11:00+02:00']];
    }

    public function testTheSameForwardInAnotherFormatIsNotAConflict(): void
    {
        $this->import(self::m15());

        self::assertCounts(['skipped' => 1, 'conflicts' => 0], $this->import(['forwarded_from' => ['author' => 'petro', 'sent_at' => '2026-12-01T16:10:00.5Z']] + self::m15()));
    }

    public function testRevokedVolumeOfAForwardIsNotReported(): void
    {
        $this->import(self::m15());
        $this->confirm($this->question(), line: 3, qty: '40');
        $this->service(RejectProposal::class)($this->question());

        self::assertSame([], $this->import(self::m05())->countedForwards);
    }

    /**
     * @param array<string, mixed> $changes
     */
    #[DataProvider('provideConflicts')]
    public function testChangedMessageIsAConflict(array $changes): void
    {
        $m03 = self::row('m03', '2026-11-30T17:42:00+02:00', '35 м');
        $this->import($m03);

        $result = $this->import($changes + $m03, self::row('m04', '2026-12-01T12:05:00+02:00', 'Нове'));

        self::assertCounts(['new' => 1, 'skipped' => 0, 'conflicts' => 1], $result);
        self::assertSame('m03', $result->conflicts[0]->received->externalId);
        self::assertSame('35 м', $result->conflicts[0]->storedText);
        self::assertSame(
            ['author' => 'petro', 'text' => '35 м', 'sent_at' => '2026-11-30 15:42:00'],
            $this->connection->fetchAssociative("SELECT author, text, to_char(sent_at AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI:SS') AS sent_at FROM chat_message WHERE external_id = 'm03'"),
        );
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideConflicts(): iterable
    {
        yield 'text' => [['text' => '53 м']];
        yield 'author' => [['author' => 'ivan']];
        yield 'time' => [['sent_at' => '2026-11-30T17:43:00+02:00']];
    }

    public function testTheSameMomentInAnotherFormatIsNotAConflict(): void
    {
        $this->import(self::row('m03', '2026-11-30T17:42:00+02:00', '35 м'));

        self::assertCounts(['new' => 0, 'skipped' => 1, 'conflicts' => 0], $this->import(self::row('m03', '2026-11-30T15:42:00.700Z', '35 м')));
    }

    public function testOneIdSeveralTimesInAFile(): void
    {
        $time = '2026-11-30T17:42:00+02:00';

        $result = $this->import(self::row('m03', $time, '35 м'), self::row('m03', $time, '53 м'), self::row('m03', $time, '35 м'));

        self::assertCounts(['new' => 1, 'skipped' => 1, 'conflicts' => 1], $result);
        self::assertSame(['35 м'], $this->connection->fetchFirstColumn('SELECT text FROM chat_message'));
    }

    public function testTheSameIdInAnotherChatIsANewMessage(): void
    {
        $message = self::row('m03', '2026-11-30T17:42:00+02:00', '35 м');
        $this->import($message);

        self::assertCounts(['new' => 1, 'skipped' => 1, 'conflicts' => 0], $this->import($message, ['chat' => 'Склад', 'text' => '53 м'] + $message));
    }

    public function testUnknownAuthorIsImported(): void
    {
        self::assertCounts(['new' => 1], $this->import(self::row('m01', '2026-11-30T17:42:00+02:00', 'Привіт', ['author' => 'stranger'])));
    }

    public function testNothingIsImportedFromABrokenFile(): void
    {
        $valid = self::row('m01', '2026-11-30T17:42:00+02:00', 'Привіт');

        $this->assertRefused(RuleCode::InvalidFile, fn () => $this->import($valid, ['id' => 'm02', 'author' => null] + $valid, ['id' => 'm03'] + $valid));

        self::assertSame(0, $this->connection->fetchOne('SELECT count(*) FROM chat_message'));
    }

    /**
     * @param array<string, mixed> ...$messages
     */
    private function import(array ...$messages): ImportResult
    {
        return $this->importFile(self::json(...$messages));
    }

    private function importFile(string $json): ImportResult
    {
        return $this->service(ImportChat::class)($this->estimateId(), 'chat.json', $json);
    }

    private function question(string $message = 'm15'): int
    {
        return (int) $this->connection->fetchOne("SELECT id FROM proposal WHERE kind = 'question' AND chat_message_id = ?", [$this->message($message)]);
    }

    private function addByHand(string $message, int $line, string $qty): int
    {
        return $this->service(AddProposal::class)($this->message($message), $this->lineId($line), Decimal::parse($qty, Decimal::QTY_SCALE));
    }

    /**
     * @param array<string, int> $expected only the numbers that matter for the test
     */
    private static function assertCounts(array $expected, ImportResult $result): void
    {
        $actual = [
            'new' => $result->new, 'skipped' => $result->skipped, 'conflicts' => \count($result->conflicts),
            'forwards' => $result->forwards, 'lost' => $result->forwardsWithoutOriginal,
        ];
        self::assertEquals($expected, array_intersect_key($actual, $expected));
    }

    private function assertLinked(string $forward, ?string $original): void
    {
        self::assertSame($original, $this->connection->fetchOne(
            'SELECT original.external_id FROM chat_message message LEFT JOIN chat_message original ON original.id = message.forward_of_message_id WHERE message.external_id = ?',
            [$forward],
        ));
    }

    private function assertQuestions(int $expected): void
    {
        self::assertSame($expected, $this->connection->fetchOne('SELECT count(*) FROM proposal'));
        self::assertSame($expected, $this->connection->fetchOne("SELECT count(*) FROM proposal WHERE kind = 'question' AND status = 'pending'"));
    }

    /**
     * @return array<string, mixed>|false
     */
    private function statusOf(string $message): array|false
    {
        return $this->connection->fetchAssociative('SELECT extraction_status, processed_by FROM chat_message WHERE external_id = ?', [$message]);
    }

    /**
     * @param array<string, mixed> $changes
     *
     * @return array<string, mixed>
     */
    private static function m05(array $changes = []): array
    {
        return self::row('m05', '2026-12-01T18:10:00+02:00', 'Сьогодні протягнули 40 м кабелю 3х2,5', $changes);
    }

    /**
     * @return array<string, mixed>
     */
    private static function m15(): array
    {
        return self::row('m15', '2026-12-04T17:52:00+02:00', 'Сьогодні протягнули 40 м кабелю 3х2,5', [
            'forwarded_from' => ['author' => 'petro', 'sent_at' => '2026-12-01T18:10:00+02:00'],
        ]);
    }

    /**
     * @param array<string, mixed> $changes
     *
     * @return array<string, mixed>
     */
    private static function row(string $id, string $sentAt, string $text, array $changes = []): array
    {
        return $changes + ['id' => $id, 'chat' => 'Вигадана 7 — монтаж', 'sent_at' => $sentAt, 'author' => 'petro', 'text' => $text];
    }

    /**
     * @param array<string, mixed> ...$messages
     */
    private static function json(array ...$messages): string
    {
        return json_encode($messages, \JSON_THROW_ON_ERROR);
    }
}
