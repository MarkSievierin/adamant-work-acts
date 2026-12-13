<?php

declare(strict_types=1);

namespace App\Tests\Import;

use App\Import\ChatExportParser;
use App\Rule\RuleCode;
use App\Rule\RuleViolation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ChatExportParserTest extends TestCase
{
    private const array VALID = ['id' => 'm01', 'chat' => 'Test', 'sent_at' => '2026-12-01T18:10:00+02:00', 'author' => 'petro', 'text' => 'Привіт'];

    public function testReadsTheChatOfTheTask(): void
    {
        $messages = (new ChatExportParser())->parse((string) file_get_contents(__DIR__.'/../../data/povidomlennya.json'));

        self::assertCount(20, $messages);
        self::assertSame('m03', $messages[2]->externalId);
        self::assertSame('Вигадана 7 — монтаж', $messages[2]->chat);
        self::assertSame('petro', $messages[2]->author);
        self::assertSame('І ще штробили 35 м по цеглі', $messages[2]->text);
        self::assertSame('2026-11-30T15:42:00+00:00', $messages[2]->sentAt->setTimezone(new \DateTimeZone('UTC'))->format(\DATE_ATOM));
        self::assertNull($messages[2]->forwardedFrom);
        self::assertSame(['author' => 'petro', 'sent_at' => '2026-12-01T18:10:00+02:00'], $messages[14]->forwardedFrom);
        self::assertSame(['photo'], $messages[16]->attachments);
    }

    public function testMessageWithoutTextIsAllowed(): void
    {
        $message = self::VALID;
        unset($message['text']);

        self::assertNull((new ChatExportParser())->parse(self::json($message + ['attachments' => ['voice']]))[0]->text);
    }

    public function testFractionsOfASecondAreCut(): void
    {
        $messages = (new ChatExportParser())->parse(self::json(['sent_at' => '2026-12-01T16:10:00.987Z'] + self::VALID));

        self::assertSame('2026-12-01T16:10:00.000+00:00', $messages[0]->sentAt->format(\DATE_RFC3339_EXTENDED));
    }

    public function testByteOrderMarkIsIgnored(): void
    {
        self::assertCount(1, (new ChatExportParser())->parse("\u{FEFF}".self::json(self::VALID)));
    }

    #[DataProvider('provideInvalidFiles')]
    public function testRefusesAFileOfAnotherFormat(string $json): void
    {
        $this->assertRefused($json);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideInvalidFiles(): iterable
    {
        yield 'not JSON' => ['Доброго ранку'];
        yield 'empty file' => [''];
        yield 'a number' => ['5'];
        yield 'no messages' => ['[]'];
        yield 'one message instead of a list' => [(string) json_encode(self::VALID)];
        yield 'the estimate' => [(string) file_get_contents(__DIR__.'/../../data/koshtorys.json')];
        yield 'the chat members' => [(string) file_get_contents(__DIR__.'/../../data/komanda.json')];
        yield 'a list of texts' => ['["Привіт"]'];
    }

    /**
     * @param array<string, mixed> $changes
     */
    #[DataProvider('provideInvalidMessages')]
    public function testNamesTheMessageAndTheField(string $field, array $changes): void
    {
        $violation = $this->assertRefused(self::json(self::VALID, $changes + self::VALID, self::VALID));

        self::assertSame(['message_number' => 2, 'field' => $field], $violation->details);
        self::assertStringContainsString('Повідомлення 2', $violation->getMessage());
        self::assertStringContainsString($field, $violation->getMessage());
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function provideInvalidMessages(): iterable
    {
        yield 'no author' => ['author', ['author' => null]];
        yield 'empty id' => ['id', ['id' => '']];
        yield 'id is a number' => ['id', ['id' => 5]];
        yield 'no chat' => ['chat', ['chat' => null]];
        yield 'chat is too long' => ['chat', ['chat' => str_repeat('ї', 256)]];
        yield 'id is too long' => ['id', ['id' => str_repeat('m', 65)]];
        yield 'author is too long' => ['author', ['author' => str_repeat('a', 65)]];
        yield 'text is a list' => ['text', ['text' => ['a']]];
        yield 'zero byte that PostgreSQL cannot store' => ['text', ['text' => "a\0b"]];
        yield 'no time' => ['sent_at', ['sent_at' => null]];
        yield 'time without an offset' => ['sent_at', ['sent_at' => '2026-12-01T18:10:00']];
        yield 'time in words' => ['sent_at', ['sent_at' => 'yesterday']];
        yield 'date that does not exist' => ['sent_at', ['sent_at' => '2026-02-31T18:10:00+02:00']];
        yield 'forward is a text' => ['forwarded_from', ['forwarded_from' => 'petro']];
        yield 'forward without an author' => ['forwarded_from.author', ['forwarded_from' => ['sent_at' => '2026-12-01T18:10:00+02:00']]];
        yield 'forward without a time' => ['forwarded_from.sent_at', ['forwarded_from' => ['author' => 'petro']]];
        yield 'attachments are a text' => ['attachments', ['attachments' => 'photo']];
        yield 'attachment is a number' => ['attachments', ['attachments' => [1]]];
    }

    private function assertRefused(string $json): RuleViolation
    {
        try {
            (new ChatExportParser())->parse($json);
        } catch (RuleViolation $violation) {
            self::assertSame(RuleCode::InvalidFile, $violation->rule);

            return $violation;
        }

        self::fail('The file was accepted.');
    }

    /**
     * @param array<string, mixed> ...$messages
     */
    private static function json(array ...$messages): string
    {
        return json_encode($messages, \JSON_THROW_ON_ERROR);
    }
}
