<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ExtractionRunStatus;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * One attempt to get proposals from the language model.
 */
#[ORM\Entity]
final class ExtractionRun
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        public private(set) Estimate $estimate,
        #[ORM\Column(length: 64)]
        public private(set) string $model,
        #[ORM\Column(length: 16)]
        public private(set) ExtractionRunStatus $status,
        /* For the engineer. A run that is ok can have a remark here too. */
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        public private(set) ?string $error,
        /* Text and not JSON: a broken answer must be stored as well. */
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        public private(set) ?string $rawResponse,
        #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
        public private(set) \DateTimeImmutable $createdAt,
    ) {
    }

    /**
     * Proposals need the run before it is known how many of them can be saved.
     */
    public function finish(ExtractionRunStatus $status, ?string $error): void
    {
        $this->status = $status;
        $this->error = $error;
    }
}
