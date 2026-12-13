<?php

declare(strict_types=1);

namespace App\Http\Request;

use App\Http\Constraint\DecimalString;
use App\Http\Constraint\LimitedText;
use App\Number\Decimal;
use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * Work on a line of the estimate, or an extra work with a description.
 */
final readonly class AddProposalRequest
{
    public function __construct(
        #[DecimalString(Decimal::QTY_SCALE)]
        public string $qty,
        #[SerializedName('line_id')]
        public ?int $lineId = null,
        #[LimitedText(LimitedText::DESCRIPTION)]
        public ?string $description = null,
        #[LimitedText(LimitedText::UNIT)]
        public ?string $unit = null,
    ) {
    }
}
