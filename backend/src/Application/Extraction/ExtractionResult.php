<?php

declare(strict_types=1);

namespace App\Application\Extraction;

use App\Enum\ExtractionRunStatus;

final readonly class ExtractionResult
{
    /**
     * @param string|null          $error    why the run failed, or a remark about a run that did not
     * @param list<MessageFailure> $failures
     * @param int                  $skipped  processed by somebody else while the model was answering
     * @param int                  $notSent  did not fit into this run
     */
    public function __construct(
        public int $runId,
        public ExtractionRunStatus $status,
        public ?string $error,
        public int $saved,
        public array $failures,
        public int $skipped,
        public int $notSent,
    ) {
    }
}
