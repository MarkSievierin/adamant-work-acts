<?php

declare(strict_types=1);

namespace App\Entity;

use App\Number\Decimal;
use BcMath\Number;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Volume that the engineer confirmed. A change revokes the row and adds a new one,
 * so the history stays and one proposal has at most one active row.
 *
 * Flush the revocation before adding the new row: Doctrine runs inserts before updates,
 * and the unique index on active rows would reject the insert.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_confirmed_work_active_proposal', columns: ['proposal_id'], options: ['where' => '(revoked_at IS NULL)'])]
final class ConfirmedWork
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $revokedAt = null;

    /**
     * @param Number|null $overEstimateQty the excess over the estimate that the engineer acknowledged
     */
    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        public private(set) Proposal $proposal,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        public private(set) EstimateLine $estimateLine,
        #[ORM\Column(type: Types::NUMBER, precision: 12, scale: Decimal::QTY_SCALE)]
        public private(set) Number $qty,
        #[ORM\Column(type: Types::NUMBER, precision: 12, scale: Decimal::QTY_SCALE, nullable: true)]
        public private(set) ?Number $overEstimateQty,
        #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
        public private(set) \DateTimeImmutable $confirmedAt,
    ) {
    }
}
