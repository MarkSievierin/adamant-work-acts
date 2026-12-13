<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ChatImport;
use App\Entity\ChatMessage;
use App\Entity\Estimate;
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

    /**
     * @param list<string> $chats
     *
     * @return list<ChatMessage>
     */
    public function ofChats(Estimate $estimate, array $chats): array
    {
        return $this->entityManager->getRepository(ChatMessage::class)->findBy(['estimate' => $estimate, 'chat' => array_values(array_unique($chats))]);
    }

    /**
     * @return list<ChatMessage>
     */
    public function forwardsWithoutOriginal(Estimate $estimate): array
    {
        /* @var list<ChatMessage> */
        return $this->entityManager->createQuery(
            'SELECT message FROM App\Entity\ChatMessage message
            WHERE message.estimate = :estimate AND message.forwardedFrom IS NOT NULL AND message.forwardOfMessage IS NULL
            ORDER BY message.id',
        )
            ->setParameter('estimate', $estimate)
            ->getResult();
    }

    /**
     * The original of the message and its forwards, as far as they are in the system.
     * A link is not needed for it: the original may be unknown.
     *
     * @return list<ChatMessage>
     */
    public function copiesOf(ChatMessage $message): array
    {
        $query = $this->entityManager->createQueryBuilder()
            ->select('message')
            ->from(ChatMessage::class, 'message')
            ->where('message.estimate = :estimate AND message.forwardedFrom IS NOT NULL')
            ->setParameter('estimate', $message->estimate)
            ->orderBy('message.id');
        if (null === $message->text) {
            $query->andWhere('message.text IS NULL');
        } else {
            $query->andWhere('message.text = :text')->setParameter('text', $message->text);
        }
        /** @var list<ChatMessage> $forwards */
        $forwards = $query->getQuery()->getResult();

        return [...$this->originalsOf($message), ...array_values(array_filter($forwards, $message->isCopyOf(...)))];
    }

    /**
     * A forward names the first author, so another forward is never the original.
     * By author and time, not by text: a chat may have thousands of photos without a text.
     *
     * @return list<ChatMessage>
     */
    public function originalsOf(ChatMessage $forward): array
    {
        $candidates = $this->entityManager->getRepository(ChatMessage::class)->findBy([
            'estimate' => $forward->estimate,
            'author' => $forward->firstAuthor(),
            'sentAt' => $forward->firstSentAt(),
            'forwardedFrom' => null,
        ], ['id' => 'ASC']);

        return array_values(array_filter($candidates, $forward->isCopyOf(...)));
    }

    public function addImport(ChatImport $import): void
    {
        $this->entityManager->persist($import);
    }

    public function add(ChatMessage $message): void
    {
        $this->entityManager->persist($message);
    }
}
