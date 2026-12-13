<?php

declare(strict_types=1);

namespace App\Http\Request;

use App\Http\Constraint\DecimalString;
use App\Http\Constraint\LimitedText;
use App\Number\Decimal;

/**
 * Without a field the value of the proposal is used.
 */
final readonly class AcceptExtraRequest
{
    public function __construct(
        #[LimitedText(LimitedText::DESCRIPTION)]
        public ?string $description = null,
        #[LimitedText(LimitedText::UNIT)]
        public ?string $unit = null,
        #[DecimalString(Decimal::QTY_SCALE)]
        public ?string $qty = null,
        #[LimitedText(LimitedText::DESCRIPTION)]
        public ?string $note = null,
    ) {
    }
}
