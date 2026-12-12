<?php

declare(strict_types=1);

namespace App\Application\ReferenceData;

use App\Import\ChatMemberParser;
use App\Repository\ChatMemberRepository;
use Doctrine\ORM\EntityManagerInterface;

final readonly class LoadChatMembers
{
    public function __construct(
        private ChatMemberParser $parser,
        private ChatMemberRepository $members,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(string $json): void
    {
        foreach ($this->parser->parse($json) as $member) {
            $existing = $this->members->find($member->code);
            if (null === $existing) {
                $this->members->add($member);
            } else {
                $existing->update($member->name, $member->role);
            }
        }

        $this->entityManager->flush();
    }
}
