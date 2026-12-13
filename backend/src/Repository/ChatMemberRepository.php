<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ChatMember;
use Doctrine\ORM\EntityManagerInterface;

final readonly class ChatMemberRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function find(string $code): ?ChatMember
    {
        return $this->entityManager->find(ChatMember::class, $code);
    }

    /**
     * @return list<ChatMember>
     */
    public function all(): array
    {
        return $this->entityManager->getRepository(ChatMember::class)->findBy([], ['code' => 'ASC']);
    }

    public function add(ChatMember $member): void
    {
        $this->entityManager->persist($member);
    }
}
