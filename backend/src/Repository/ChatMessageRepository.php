<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ChatImport;
use App\Entity\ChatMessage;
use App\Entity\Estimate;
use App\Enum\MessageExtractionStatus;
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
            ?? throw self::notFound();
    }

    /**
     * Does not load the message: it has to be read after the estimate is locked.
     */
    public function estimateIdOf(int $id): int
    {
        $estimateId = $this->entityManager->getConnection()->fetchOne('SELECT estimate_id FROM chat_message WHERE id = ?', [$id]);

        return \is_int($estimateId) ? $estimateId : throw self::notFound();
    }

    /**
     * @param list<int> $ids
     *
     * @return array<int, ChatMessage> by id
     */
    public function byIds(array $ids): array
    {
        $messages = [];
        foreach ($this->entityManager->getRepository(ChatMessage::class)->findBy(['id' => $ids]) as $message) {
            $messages[(int) $message->id] = $message;
        }

        return $messages;
    }

    /**
     * The oldest first: a correction must not be sent before the message that it corrects.
     *
     * @return list<ChatMessage>
     */
    public function toExtract(int $estimateId, int $limit): array
    {
        return $this->entityManager->getRepository(ChatMessage::class)->findBy(self::unprocessed($estimateId), ['sentAt' => 'ASC', 'id' => 'ASC'], $limit);
    }

    public function countToExtract(int $estimateId): int
    {
        return $this->entityManager->getRepository(ChatMessage::class)->count(self::unprocessed($estimateId));
    }

    /**
     * Without linked forwards: they only repeat their originals.
     *
     * @return list<ChatMessage> the oldest first
     */
    public function latestProcessed(int $estimateId, int $limit): array
    {
        return array_reverse($this->entityManager->getRepository(ChatMessage::class)->findBy(
            ['estimate' => $estimateId, 'extractionStatus' => MessageExtractionStatus::Done, 'forwardOfMessage' => null],
            ['sentAt' => 'DESC', 'id' => 'DESC'],
            $limit,
        ));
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

    /**
     * @return array{estimate: int, extractionStatus: list<MessageExtractionStatus>}
     */
    private static function unprocessed(int $estimateId): array
    {
        return ['estimate' => $estimateId, 'extractionStatus' => [MessageExtractionStatus::Pending, MessageExtractionStatus::Failed]];
    }

    private static function notFound(): RuleViolation
    {
        return new RuleViolation(RuleCode::NotFound, 'Повідомлення не знайдено.');
    }
}
