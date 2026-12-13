<?php

declare(strict_types=1);

namespace App\Http\Request;

use App\Http\Constraint\DecimalString;
use App\Number\Decimal;
use Symfony\Component\Serializer\Attribute\SerializedName;

/**
 * For a proposal and for confirmed volume. Without a field its present value stays.
 */
final readonly class ConfirmRequest
{
    public function __construct(
        #[SerializedName('line_id')]
        public ?int $lineId = null,
        #[DecimalString(Decimal::QTY_SCALE)]
        public ?string $qty = null,
        #[SerializedName('acknowledged_excess')]
        #[DecimalString(Decimal::QTY_SCALE)]
        public ?string $acknowledgedExcess = null,
        #[SerializedName('separate_work')]
        public bool $separateWork = false,
    ) {
    }
}
