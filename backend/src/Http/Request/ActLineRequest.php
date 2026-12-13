<?php

declare(strict_types=1);

namespace App\Http\Request;

use App\Http\Constraint\DecimalString;
use App\Number\Decimal;
use Symfony\Component\Serializer\Attribute\SerializedName;

final readonly class ActLineRequest
{
    public function __construct(
        #[SerializedName('line_id')]
        public int $lineId,
        #[DecimalString(Decimal::QTY_SCALE)]
        public string $qty,
    ) {
    }
}
