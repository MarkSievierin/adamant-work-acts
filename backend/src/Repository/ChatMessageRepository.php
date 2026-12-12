<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ChatMessage;
use App\Rule\RuleCode;
use App\Rule\RuleViolation;
use Doctrine\ORM\EntityManagerInterface;

final readonly class ChatMessageRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function get(int $id): ChatMessage
    {
        return $this->entityManager->find(ChatMessage::class, $id)
            ?? throw new RuleViolation(RuleCode::NotFound, 'Повідомлення не знайдено.');
    }
}
