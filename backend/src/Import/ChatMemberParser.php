<?php

declare(strict_types=1);

namespace App\Import;

use App\Entity\ChatMember;

/**
 * Reads the format of `komanda.json`.
 */
final readonly class ChatMemberParser
{
    /**
     * @return list<ChatMember>
     *
     * @throws \JsonException
     */
    public function parse(string $json): array
    {
        /** @var list<array{id: string, name: string, role: string}> $members */
        $members = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);

        return array_map(static fn (array $member) => new ChatMember($member['id'], $member['name'], $member['role']), $members);
    }
}
