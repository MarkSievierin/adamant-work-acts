<?php

declare(strict_types=1);

namespace App\Extraction;

use App\Enum\ProposalKind;
use App\Enum\ProposalStatus;

/**
 * A saved proposal that a correction or a duplicate can refer to.
 */
final readonly class RequestedProposal
{
    public function __construct(
        public string $key,
        public ProposalKind $kind,
        public ProposalStatus $status,
        public ?int $line,
        public ?string $qty,
        public ?string $unit,
        public ?string $description,
        public ?string $related,
    ) {
    }
}
