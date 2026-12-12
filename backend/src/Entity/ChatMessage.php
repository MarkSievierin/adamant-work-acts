<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\MessageExtractionStatus;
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
}
