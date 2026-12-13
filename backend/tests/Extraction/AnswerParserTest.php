<?php

declare(strict_types=1);

namespace App\Tests\Extraction;

use App\Enum\ProposalKind;
use App\Enum\ProposalStatus;
use App\Extraction\AnswerParser;
use App\Extraction\ExtractionRequest;
use App\Extraction\ParsedAnswer;
use App\Extraction\RequestedLine;
use App\Extraction\RequestedMessage;
use App\Extraction\RequestedProposal;
use App\Extraction\UnreadableAnswer;
use App\Number\Decimal;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Messages 10, 11 and 12 are sent, in this order. Proposal p7 of message 5 is the context.
 */
final class AnswerParserTest extends TestCase
{
    private const array WORK = ['kind' => 'work', 'line' => 1, 'qty' => 35];

    /**
     * @param array<string, mixed> $proposal
     */
    #[DataProvider('provideValidProposals')]
    public function testValidProposal(array $proposal): void
    {
        $answer = $this->parse([['message' => 11, 'proposals' => [$proposal]]]);

        self::assertArrayHasKey(11, $answer->proposals, $answer->errors[11] ?? '');
        self::assertSame($proposal['kind'], $answer->proposals[11][0]->kind->value);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function provideValidProposals(): iterable
    {
        yield 'work' => [self::WORK];
        yield 'largest quantity' => [['qty' => '999999999.999'] + self::WORK];
        yield 'longest unit' => [['unit' => str_repeat('м', 16)] + self::WORK];
        yield 'fields without a value' => [self::WORK + ['unit' => null, 'approximate' => null, 'description' => null, 'reason' => null, 'related' => null]];
        yield 'extra work' => [['kind' => 'extra', 'description' => 'Датчики руху', 'qty' => 3, 'unit' => 'шт']];
        yield 'extra work without a quantity' => [['kind' => 'extra', 'description' => 'Датчики руху']];
        yield 'question with a quantity' => [['kind' => 'question', 'description' => 'Який кабель?', 'qty' => 45]];
        yield 'question with a line' => [['kind' => 'question', 'description' => 'Скільки розеток?', 'line' => 6]];
        yield 'duplicate of a saved proposal' => [['kind' => 'duplicate', 'related' => 'p7']];
        yield 'duplicate from the same answer' => [['kind' => 'duplicate', 'related' => '10:1']];
        yield 'correction without a line' => [['kind' => 'correction', 'related' => 'p7', 'qty' => 35]];
        yield 'no work' => [['kind' => 'none', 'reason' => 'Привезли матеріали']];
    }

    public function testValuesAreKept(): void
    {
        $answer = $this->parse([['message' => 10, 'proposals' => [
            ['kind' => 'work', 'line' => 6, 'qty' => 40.5, 'unit' => " м\u{A0}", 'approximate' => true, 'description' => ' Кабель ', 'reason' => 'Так написано'],
            ['kind' => 'duplicate', 'related' => 'p7'],
        ]]]);

        [$work, $duplicate] = $answer->proposals[10];
        self::assertSame(ProposalKind::Work, $work->kind);
        self::assertSame(6, $work->lineNo);
        self::assertNotNull($work->qty);
        self::assertSame('40.5', Decimal::format($work->qty));
        self::assertSame(['м', true, 'Кабель', 'Так написано'], [$work->unit, $work->approximate, $work->description, $work->reason]);
        self::assertNull($work->related);
        self::assertSame(7, $duplicate->related?->savedId);
        self::assertFalse($duplicate->approximate);
    }

    /**
     * @param array<string, mixed> $proposal
     */
    #[DataProvider('provideInvalidProposals')]
    public function testInvalidProposalFailsOnlyItsMessage(string $reason, array $proposal): void
    {
        $answer = $this->parse([
            ['message' => 10, 'proposals' => [self::WORK]],
            ['message' => 11, 'proposals' => [self::WORK, $proposal]],
            ['message' => 12, 'proposals' => [self::WORK]],
        ]);

        self::assertSame([10, 12], array_keys($answer->proposals));
        self::assertSame([11], array_keys($answer->errors));
        self::assertStringContainsString('Пропозиція 2', $answer->errors[11]);
        self::assertStringContainsString($reason, $answer->errors[11]);
        self::assertTrue(mb_check_encoding($answer->errors[11], 'UTF-8'));
        self::assertStringNotContainsString("\0", $answer->errors[11]);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function provideInvalidProposals(): iterable
    {
        yield 'without a kind' => ['тип', ['line' => 1, 'qty' => 35]];
        yield 'unknown kind' => ['тип', ['kind' => "a\0b"] + self::WORK];

        yield 'line that does not exist' => ['99', ['line' => 99] + self::WORK];
        yield 'line as a text' => ['рядок', ['line' => '1'] + self::WORK];
        yield 'work without a line' => ['рядок', ['line' => null] + self::WORK];
        yield 'extra work with a line' => ['рядок', ['kind' => 'extra', 'description' => '4 інтернет-розетки', 'line' => 6]];

        yield 'work without a quantity' => ['кількість', ['qty' => null] + self::WORK];
        yield 'zero' => ['кількість', ['qty' => 0] + self::WORK];
        yield 'negative' => ['кількість', ['qty' => -5] + self::WORK];
        yield 'four decimal places' => ['кількість', ['qty' => '0.1234'] + self::WORK];
        yield 'too large for the column' => ['кількість', ['qty' => 1_000_000_000] + self::WORK];
        yield 'huge number' => ['кількість', ['qty' => 1e30] + self::WORK];
        yield 'text instead of a number' => ['кількість', ['qty' => "пару\0"] + self::WORK];
        yield 'true is not 1' => ['кількість', ['qty' => true] + self::WORK];
        yield 'list instead of a number' => ['кількість', ['qty' => [35]] + self::WORK];
        yield 'negative correction' => ['кількість', ['kind' => 'correction', 'related' => 'p7', 'qty' => -1]];
        yield 'correction without a quantity' => ['кількість', ['kind' => 'correction', 'related' => 'p7']];
        yield 'zero in a question' => ['кількість', ['kind' => 'question', 'description' => 'Скільки?', 'qty' => 0]];

        yield 'unit of 17 characters' => ['одиниц', ['unit' => str_repeat('м', 17)] + self::WORK];
        yield 'unit with a null byte' => ['одиниц', ['unit' => "м\0"] + self::WORK];
        yield 'unit as a number' => ['одиниц', ['unit' => 5] + self::WORK];
        yield 'description with a null byte' => ['опис', ['description' => "Кабель\0"] + self::WORK];
        yield 'reason with a null byte' => ['пояснення', ['reason' => "Так\0"] + self::WORK];
        yield 'approximate as a text' => ['приблизно', ['approximate' => 'false'] + self::WORK];

        yield 'question without a text' => ['опис', ['kind' => 'question', 'description' => '  ']];
        yield 'question of invisible characters' => ['опис', ['kind' => 'question', 'description' => "\u{A0}\u{2003}\u{200B}"]];
        yield 'extra work without a description' => ['опис', ['kind' => 'extra', 'qty' => 3]];
        yield 'no work without a reason' => ['пояснення', ['kind' => 'none', 'reason' => ' ']];
        yield 'no work together with a work' => ['робіт немає', ['kind' => 'none', 'reason' => 'Немає']];

        yield 'duplicate of nothing' => ['посилання', ['kind' => 'duplicate']];
        yield 'correction of nothing' => ['посилання', ['kind' => 'correction', 'qty' => 35]];
        yield 'work with a reference' => ['посилання', ['related' => 'p7'] + self::WORK];
        yield 'saved proposal that was not sent' => ['посилання', ['kind' => 'duplicate', 'related' => 'p8']];
        yield 'external id instead of a key' => ['посилання', ['kind' => 'duplicate', 'related' => 'm05']];
        yield 'key with a line break' => ['посилання', ['kind' => 'duplicate', 'related' => "p7\n"]];
        yield 'new key with a line break' => ['посилання', ['kind' => 'duplicate', 'related' => "10:1\n"]];
        yield 'reference as a number' => ['посилання', ['kind' => 'duplicate', 'related' => 7]];
        yield 'later message' => ['посилання', ['kind' => 'duplicate', 'related' => '12:1']];
        yield 'the same message' => ['посилання', ['kind' => 'duplicate', 'related' => '11:1']];
        yield 'message that was not sent' => ['посилання', ['kind' => 'duplicate', 'related' => '99:1']];
        yield 'new key of a processed message' => ['посилання', ['kind' => 'duplicate', 'related' => '5:1']];
    }

    /**
     * @param list<mixed> $results
     */
    #[DataProvider('provideInvalidResults')]
    public function testInvalidResultOfAMessage(array $results): void
    {
        $answer = $this->parse([
            ['message' => 10, 'proposals' => [self::WORK]],
            ['message' => 12, 'proposals' => [self::WORK]],
            ...$results,
        ]);

        self::assertSame([10, 12], array_keys($answer->proposals));
        self::assertSame([11], array_keys($answer->errors));
    }

    /**
     * @return iterable<string, array{list<mixed>}>
     */
    public static function provideInvalidResults(): iterable
    {
        yield 'no result' => [[]];
        yield 'empty list' => [[['message' => 11, 'proposals' => []]]];
        yield 'no list' => [[['message' => 11]]];
        yield 'object instead of a list' => [[['message' => 11, 'proposals' => ['first' => self::WORK]]]];
        yield 'proposal is not an object' => [[['message' => 11, 'proposals' => ['work']]]];
        yield 'no work with a quantity' => [[['message' => 11, 'proposals' => [['kind' => 'none', 'reason' => 'Немає', 'qty' => 5]]]]];
        yield 'no work with a line' => [[['message' => 11, 'proposals' => [['kind' => 'none', 'reason' => 'Немає', 'line' => 1]]]]];
        yield 'two results' => [[['message' => 11, 'proposals' => [self::WORK]], ['message' => 11, 'proposals' => [self::WORK]]]];
        yield 'three results' => [array_fill(0, 3, ['message' => 11, 'proposals' => [self::WORK]])];
        yield 'invalid and valid result' => [[['message' => 11, 'proposals' => []], ['message' => 11, 'proposals' => [self::WORK]]]];
    }

    public function testUnknownResultsAreCounted(): void
    {
        $all = array_map(static fn (int $id) => ['message' => $id, 'proposals' => [self::WORK]], [10, 11, 12]);

        $answer = $this->parse([...$all, ['message' => 5, 'proposals' => [self::WORK]], ['message' => '10', 'proposals' => [self::WORK]], 'text']);

        self::assertSame([10, 11, 12], array_keys($answer->proposals));
        self::assertSame([], $answer->errors);
        self::assertSame(3, $answer->unknown);
    }

    #[DataProvider('provideUnreadableAnswers')]
    public function testUnreadableAnswer(string $answer): void
    {
        $this->expectException(UnreadableAnswer::class);

        new AnswerParser()->parse($answer, self::request());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideUnreadableAnswers(): iterable
    {
        yield 'empty' => [''];
        yield 'text' => ['Вибачте, я не можу допомогти'];
        yield 'cut' => ['{"messages": [{"message": 10'];
        yield 'number' => ['5'];
        yield 'null' => ['null'];
        yield 'list without the object' => ['[]'];
        yield 'object instead of the list' => ['{"messages": {"10": []}}'];
        yield 'broken letter' => ["{\"messages\": [\"\xD0\"]}"];
        yield 'null byte' => ["{\"messages\": []}\0"];
    }

    /**
     * @param list<mixed> $results
     */
    private function parse(array $results): ParsedAnswer
    {
        return new AnswerParser()->parse(json_encode(['messages' => $results], \JSON_THROW_ON_ERROR), self::request());
    }

    private static function request(): ExtractionRequest
    {
        $message = static fn (int $id, RequestedProposal ...$proposals) => new RequestedMessage($id, 'Чат', 'petro', '2026-12-01T18:10:00+02:00', 'Текст', [], array_values($proposals));

        return new ExtractionRequest(
            [new RequestedLine(1, 'Штроблення', 'м'), new RequestedLine(6, 'Розетка', 'шт')],
            [],
            [$message(10), $message(11), $message(12)],
            [$message(5, new RequestedProposal('p7', ProposalKind::Work, ProposalStatus::Pending, 1, '40', 'м', null, null))],
        );
    }
}
