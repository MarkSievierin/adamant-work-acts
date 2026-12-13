<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\MessageExtractionStatus;
use App\Enum\MessageProcessor;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_chat_message_external', columns: ['estimate_id', 'chat', 'external_id'])]
final class ChatMessage
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column(length: 16)]
    public private(set) MessageExtractionStatus $extractionStatus = MessageExtractionStatus::Pending;

    /** Set together with the status "done". The first one stays. */
    #[ORM\Column(length: 16, nullable: true)]
    public private(set) ?MessageProcessor $processedBy = null;

    /**
     * @param array{author: string, sent_at: string}|null $forwardedFrom
     * @param list<string>                                $attachments
     */
    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        public private(set) Estimate $estimate,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        public private(set) ChatImport $chatImport,
        #[ORM\Column(length: 255)]
        public private(set) string $chat,
        #[ORM\Column(length: 64)]
        public private(set) string $externalId,
        #[ORM\Column(length: 64)]
        public private(set) string $author,
        #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
        public private(set) \DateTimeImmutable $sentAt,
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        public private(set) ?string $text,
        #[ORM\Column(type: Types::JSONB, nullable: true)]
        public private(set) ?array $forwardedFrom = null,
        #[ORM\ManyToOne]
        public private(set) ?self $forwardOfMessage = null,
        #[ORM\Column(type: Types::JSONB)]
        public private(set) array $attachments = [],
    ) {
    }

    public function finish(MessageProcessor $processor): void
    {
        if (MessageExtractionStatus::Done !== $this->extractionStatus) {
            $this->extractionStatus = MessageExtractionStatus::Done;
            $this->processedBy = $processor;
        }
    }

    /**
     * The next extraction takes a failed message again. A processed one stays processed.
     */
    public function fail(): void
    {
        if (MessageExtractionStatus::Done !== $this->extractionStatus) {
            $this->extractionStatus = MessageExtractionStatus::Failed;
        }
    }

    /**
     * Both repeat one text of one author and moment, and at least one of them is a forward.
     * Two equal messages that are not forwards are two reports.
     */
    public function isCopyOf(self $other): bool
    {
        return $this !== $other
            && (null !== $this->forwardedFrom || null !== $other->forwardedFrom)
            && $this->text === $other->text
            && $this->firstAuthor() === $other->firstAuthor()
            && $this->firstSentAt()->getTimestamp() === $other->firstSentAt()->getTimestamp();
    }

    /**
     * The author of the original, when this is a forward.
     */
    public function firstAuthor(): string
    {
        return $this->forwardedFrom['author'] ?? $this->author;
    }

    public function firstSentAt(): \DateTimeImmutable
    {
        return null === $this->forwardedFrom ? $this->sentAt : new \DateTimeImmutable($this->forwardedFrom['sent_at']);
    }

    public function linkToOriginal(self $original): void
    {
        $this->forwardOfMessage = $original;
    }
}
