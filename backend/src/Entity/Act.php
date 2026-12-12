<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ActStatus;
use App\Number\Decimal;
use BcMath\Number;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * An act of completed work for the customer. The totals are stored, because
 * they are a part of the document and must not change after it is created.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_act_number', columns: ['estimate_id', 'number'])]
final class Act
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    /** @var Collection<int, ActLine> */
    #[ORM\OneToMany(targetEntity: ActLine::class, mappedBy: 'act', cascade: ['persist'])]
    #[ORM\OrderBy(['lineNo' => 'ASC'])]
    public private(set) Collection $lines;

    #[ORM\Column(length: 16)]
    public private(set) ActStatus $status = ActStatus::Draft;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $sentAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $agreedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $cancelledAt = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        public private(set) Estimate $estimate,
        #[ORM\Column]
        public private(set) int $number,
        #[ORM\Column(type: Types::DATE_IMMUTABLE)]
        public private(set) \DateTimeImmutable $dateFrom,
        #[ORM\Column(type: Types::DATE_IMMUTABLE)]
        public private(set) \DateTimeImmutable $dateTo,
        #[ORM\Column(type: Types::NUMBER, precision: 5, scale: Decimal::RATE_SCALE)]
        public private(set) Number $vatRate,
        #[ORM\Column(type: Types::NUMBER, precision: 14, scale: Decimal::MONEY_SCALE)]
        public private(set) Number $totalWithoutVat,
        #[ORM\Column(type: Types::NUMBER, precision: 14, scale: Decimal::MONEY_SCALE)]
        public private(set) Number $vat,
        #[ORM\Column(type: Types::NUMBER, precision: 14, scale: Decimal::MONEY_SCALE)]
        public private(set) Number $totalWithVat,
        #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
        public private(set) \DateTimeImmutable $createdAt,
    ) {
        $this->lines = new ArrayCollection();
    }
}
