<?php

declare(strict_types=1);

namespace App\Tests\Application\ReferenceData;

use App\Application\ReferenceData\LoadChatMembers;
use App\Tests\DatabaseTestCase;

final class LoadChatMembersTest extends DatabaseTestCase
{
    public function testRepeatedLoadUpdatesTheRole(): void
    {
        $loadChatMembers = self::getContainer()->get(LoadChatMembers::class);

        $loadChatMembers((string) file_get_contents(__DIR__.'/../../../data/komanda.json'));
        $loadChatMembers('[{"id":"petro","name":"Петро Коваль","role":"майстер"}]');

        self::assertSame(4, $this->connection->fetchOne('SELECT count(*) FROM chat_member'));
        self::assertSame('майстер', $this->connection->fetchOne("SELECT role FROM chat_member WHERE code = 'petro'"));
    }
}
