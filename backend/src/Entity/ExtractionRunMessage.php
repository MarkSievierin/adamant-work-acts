<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\MessageOutcome;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A message that was sent in a run, and what happened to it.
 * The history stays here, while the message keeps only its last status.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_extraction_run_message', columns: ['extraction_run_id', 'chat_message_id'])]
final class ExtractionRunMessage
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    /**
     * @param string|null $error for the engineer, only when the message failed
     */
    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        public private(set) ExtractionRun $extractionRun,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        public private(set) ChatMessage $chatMessage,
        #[ORM\Column(length: 16)]
        public private(set) MessageOutcome $outcome,
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        public private(set) ?string $error = null,
    ) {
    }
}
