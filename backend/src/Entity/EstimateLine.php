<?php

declare(strict_types=1);

namespace App\Entity;

use App\Number\Decimal;
use App\Rule\Money;
use App\Rule\RuleCode;
use App\Rule\RuleViolation;
use BcMath\Number;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_estimate_line_no', columns: ['estimate_id', 'line_no'])]
final class EstimateLine
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'lines')]
        #[ORM\JoinColumn(nullable: false)]
        public private(set) Estimate $estimate,
        #[ORM\Column]
        public private(set) int $lineNo,
        #[ORM\Column(length: 255)]
        public private(set) string $name,
        #[ORM\Column(length: 16)]
        public private(set) string $unit,
        #[ORM\Column(type: Types::NUMBER, precision: 12, scale: Decimal::QTY_SCALE)]
        public private(set) Number $qty,
        #[ORM\Column(type: Types::NUMBER, precision: 14, scale: Decimal::MONEY_SCALE)]
        public private(set) Number $price,
    ) {
    }

    public function changePrice(Number $price): void
    {
        // PostgreSQL would round extra decimal places silently.
        if ($price < 0 || 0 !== $price->compare($price->round(Decimal::MONEY_SCALE))) {
            throw new RuleViolation(RuleCode::InvalidPrice, 'Ціна має бути не меншою за нуль і мати не більше двох знаків після коми.');
        }
        if ($price >= Money::limit()) {
            throw new RuleViolation(RuleCode::InvalidPrice, 'Ціна завелика.');
        }

        $this->price = $price->round(Decimal::MONEY_SCALE);
    }
}
