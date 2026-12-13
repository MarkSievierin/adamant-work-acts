<?php

declare(strict_types=1);

namespace App\Http\Request;

use App\Http\Constraint\DecimalString;
use App\Number\Decimal;

final readonly class ChangePriceRequest
{
    public function __construct(
        #[DecimalString(Decimal::MONEY_SCALE)]
        public string $price,
    ) {
    }
}
