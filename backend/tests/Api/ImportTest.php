<?php

declare(strict_types=1);

namespace App\Tests\Api;

final class ImportTest extends ApiTestCase
{
    public function testTheFileOfTheTaskTwice(): void
    {
        $file = self::taskFile('povidomlennya.json');

        $first = $this->upload($file, 'povidomlennya.json');
        $second = $this->upload($file, 'povidomlennya.json');

        self::assertSame(['new' => 20, 'skipped' => 0, 'forwards' => 1, 'forwards_without_original' => 0, 'conflicts' => [], 'counted_forwards' => []], $first);
        self::assertSame(['new' => 0, 'skipped' => 20, 'forwards' => 0, 'forwards_without_original' => 0, 'conflicts' => [], 'counted_forwards' => []], $second);
        self::assertSame('povidomlennya.json', $this->connection->fetchOne('SELECT filename FROM chat_import ORDER BY id DESC LIMIT 1'));
    }

    public function testConflict(): void
    {
        $message = array_column(json_decode(self::taskFile('povidomlennya.json'), true), null, 'id')['m03'];
        $this->upload((string) json_encode([$message]));

        $result = $this->upload((string) json_encode([['text' => 'І ще штробили 53 м по цеглі'] + $message]));

        self::assertSame([0, 0], [$result['new'], $result['skipped']]);
        self::assertSame([[
            'chat' => 'Вигадана 7 — монтаж',
            'external_id' => 'm03',
            'stored' => ['author' => 'petro', 'sent_at' => '2026-11-30T17:42:00+02:00', 'text' => 'І ще штробили 35 м по цеглі', 'forwarded_from' => null],
            'received' => ['author' => 'petro', 'sent_at' => '2026-11-30T17:42:00+02:00', 'text' => 'І ще штробили 53 м по цеглі', 'forwarded_from' => null],
        ]], $result['conflicts']);
    }

    public function testTheForwardIsAlreadyCounted(): void
    {
        $messages = array_column(json_decode(self::taskFile('povidomlennya.json'), true), null, 'id');
        $this->upload((string) json_encode([$messages['m15']]));
        $question = $this->shownProposal('m15')['id'];
        $this->api('POST', "/proposals/$question/confirm", ['line_id' => $this->lineId(3), 'qty' => '40'], 204);

        $result = $this->upload((string) json_encode([$messages['m05']]));

        self::assertSame([['original' => 'm05', 'forward' => 'm15', 'line_no' => 3, 'qty' => '40', 'unit' => 'м']], $result['counted_forwards']);
    }

    public function testWrongFiles(): void
    {
        self::assertRefusal('invalid_file', $this->upload('не JSON', status: 422));
        self::assertRefusal('invalid_file', $this->upload('', status: 422));
        self::assertRefusal('invalid_file', $this->upload(self::taskFile('koshtorys.json'), status: 422));
        self::assertRefusal('invalid_file', $this->importWithoutFile());
        self::assertSame(0, $this->connection->fetchOne('SELECT count(*) FROM chat_message'));
    }

    public function testATooLargeFile(): void
    {
        $error = self::assertRefusal('invalid_file', $this->upload(str_repeat(' ', 3 * 1024 * 1024), status: 422));

        self::assertStringContainsString('2 МБ', $error['message']);
    }

    /**
     * PHP does not read the files of such a request, so the file looks like a missing one.
     */
    public function testARequestLargerThanPhpAccepts(): void
    {
        $error = self::assertRefusal('invalid_file', $this->importWithoutFile(str_repeat('-', 9 * 1024 * 1024)));

        self::assertStringContainsString('2 МБ', $error['message']);
    }

    public function testANameThatCannotBeStored(): void
    {
        $file = self::taskFile('povidomlennya.json');

        $this->upload($file, str_repeat('ї', 300).'.json');
        $this->upload($file, "chat\xD0.json");

        self::assertSame(2, $this->connection->fetchOne("SELECT count(*) FROM chat_import WHERE filename <> 'chat.json'"));
    }
}
