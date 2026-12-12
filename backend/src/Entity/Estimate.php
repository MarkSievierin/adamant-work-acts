<?php

declare(strict_types=1);

namespace App\Entity;

use App\Number\Decimal;
use App\Rule\RuleCode;
use App\Rule\RuleViolation;
use BcMath\Number;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * The plan agreed with the customer for one object: works, quantities and prices.
 * This row is also the lock for every operation that changes volume or acts.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_estimate_object_name', columns: ['object_name'])]
final class Estimate
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    /** @var Collection<int, EstimateLine> */
    #[ORM\OneToMany(targetEntity: EstimateLine::class, mappedBy: 'estimate', cascade: ['persist'])]
    #[ORM\OrderBy(['lineNo' => 'ASC'])]
    public private(set) Collection $lines;

    public function __construct(
        #[ORM\Column(length: 255)]
        public private(set) string $objectName,
        #[ORM\Column(length: 3)]
        public private(set) string $currency,
        #[ORM\Column(type: Types::NUMBER, precision: 5, scale: Decimal::RATE_SCALE)]
        public private(set) Number $vatRate,
    ) {
        $this->lines = new ArrayCollection();
    }

    public function addLine(int $lineNo, string $name, string $unit, Number $qty, Number $price): void
    {
        $this->lines->add(new EstimateLine($this, $lineNo, $name, $unit, $qty, $price));
    }

    public function line(int $id): EstimateLine
    {
        return $this->lines->findFirst(static fn (int $key, EstimateLine $line) => $line->id === $id)
            ?? throw new RuleViolation(RuleCode::NotFound, 'У кошторисі немає такого рядка.');
    }
}
