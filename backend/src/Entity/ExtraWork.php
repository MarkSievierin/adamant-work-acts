<?php

declare(strict_types=1);

namespace App\Entity;

use App\Number\Decimal;
use BcMath\Number;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Finished work that is not in the estimate. It has no estimate line on purpose
 * and never gets into an act.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_extra_work_proposal', columns: ['proposal_id'])]
final class ExtraWork
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        public private(set) Proposal $proposal,
        #[ORM\Column(type: Types::TEXT)]
        public private(set) string $description,
        #[ORM\Column(length: 16)]
        public private(set) string $unit,
        #[ORM\Column(type: Types::NUMBER, precision: 12, scale: Decimal::QTY_SCALE)]
        public private(set) Number $qty,
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        public private(set) ?string $note,
        #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
        public private(set) \DateTimeImmutable $createdAt,
    ) {
    }

    public function editNote(?string $note): void
    {
        $this->note = $note;
    }
}
