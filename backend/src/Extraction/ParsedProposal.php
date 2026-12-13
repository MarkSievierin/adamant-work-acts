<?php

declare(strict_types=1);

namespace App\Extraction;

use App\Enum\ProposalKind;
use BcMath\Number;

/**
 * A checked proposal from the answer. Only its reference is not resolved yet: that needs the database.
 */
final readonly class ParsedProposal
{
    public function __construct(
        public ProposalKind $kind,
        public ?int $lineNo,
        public ?Number $qty,
        public ?string $unit,
        public bool $approximate,
        public ?string $description,
        public ?string $reason,
        public ?ProposalKey $related,
    ) {
    }
}
