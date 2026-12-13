<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ExtractionRunStatus;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * One attempt to get proposals from the language model. The table is also the queue: a queued run
 * is a task for the worker.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_extraction_run_active', columns: ['estimate_id'], options: ['where' => '(finished_at IS NULL)'])]
final class ExtractionRun
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column(length: 16)]
    public private(set) ExtractionRunStatus $status = ExtractionRunStatus::Queued;

    /** Written at the start: the web application does not know the settings of the model. */
    #[ORM\Column(length: 64, nullable: true)]
    public private(set) ?string $model = null;

    /** For the engineer. A run that is ok can have a remark here too. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    public private(set) ?string $error = null;

    /** Text and not JSON: a broken answer must be stored as well. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    public private(set) ?string $rawResponse = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $startedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $finishedAt = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        public private(set) Estimate $estimate,
        #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
        public private(set) \DateTimeImmutable $createdAt,
    ) {
    }

    public function start(string $model, \DateTimeImmutable $now): void
    {
        if (ExtractionRunStatus::Queued !== $this->status) {
            throw new \LogicException(\sprintf('Run %d is already started.', $this->id));
        }

        $this->status = ExtractionRunStatus::Running;
        // The name is a setting. If a wrong one did not fit, the run would stay queued and block every later one.
        $this->model = mb_substr($model, 0, 64);
        $this->startedAt = $now;
    }

    public function finish(ExtractionRunStatus $status, ?string $error, ?string $rawResponse, \DateTimeImmutable $now): void
    {
        if (ExtractionRunStatus::Running !== $this->status) {
            throw new \LogicException(\sprintf('Run %d is not running.', $this->id));
        }

        $this->status = $status;
        $this->error = $error;
        $this->rawResponse = $rawResponse;
        $this->finishedAt = $now;
    }
}
