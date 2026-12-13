<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ProposalKind;
use App\Enum\ProposalStatus;
use App\Number\Decimal;
use App\Rule\RuleCode;
use App\Rule\RuleViolation;
use BcMath\Number;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A guess about finished work. It keeps what the model said:
 * a decision of the engineer goes to ConfirmedWork or ExtraWork.
 */
#[ORM\Entity]
final class Proposal
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column(length: 16)]
    public private(set) ProposalStatus $status = ProposalStatus::Pending;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $decidedAt = null;

    /**
     * @param ExtractionRun|null $extractionRun   null when the engineer added the proposal by hand, or the import asks about a forward
     * @param string|null        $description     the extra work, or the question to the engineer
     * @param string|null        $reason          why the model decided so
     * @param self|null          $relatedProposal what a duplicate repeats or a correction replaces
     */
    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false)]
        public private(set) ChatMessage $chatMessage,
        #[ORM\ManyToOne]
        public private(set) ?ExtractionRun $extractionRun,
        #[ORM\Column(length: 16)]
        public private(set) ProposalKind $kind,
        #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
        public private(set) \DateTimeImmutable $createdAt,
        #[ORM\ManyToOne]
        public private(set) ?EstimateLine $estimateLine = null,
        #[ORM\Column(type: Types::NUMBER, precision: 12, scale: Decimal::QTY_SCALE, nullable: true)]
        public private(set) ?Number $qty = null,
        #[ORM\Column(length: 16, nullable: true)]
        public private(set) ?string $unit = null,
        #[ORM\Column]
        public private(set) bool $approximate = false,
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        public private(set) ?string $description = null,
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        public private(set) ?string $reason = null,
        #[ORM\ManyToOne]
        public private(set) ?self $relatedProposal = null,
    ) {
    }

    public function confirm(\DateTimeImmutable $now): void
    {
        if (ProposalStatus::Pending !== $this->status) {
            throw self::alreadyDecided();
        }

        $this->status = ProposalStatus::Confirmed;
        $this->decidedAt = $now;
    }

    /**
     * A confirmed proposal can be rejected too. A rejection is final.
     */
    public function reject(\DateTimeImmutable $now): void
    {
        if (ProposalStatus::Rejected === $this->status) {
            throw self::alreadyDecided();
        }

        $this->status = ProposalStatus::Rejected;
        $this->decidedAt = $now;
    }

    /**
     * Corrections and duplicates depend on the decision about the proposal that they refer to.
     */
    public function assertDecided(): void
    {
        if (ProposalStatus::Pending === $this->status) {
            throw new RuleViolation(
                RuleCode::OriginalPending,
                \sprintf('Спочатку вирішіть щодо %s: %s.', $this->chatMessage->externalId, $this->summary()),
                ['message' => $this->chatMessage->externalId, 'proposal_id' => (int) $this->id],
            );
        }
    }

    /**
     * A proposal and its corrections have one volume. This is the proposal that they all refer to.
     */
    public function groupRoot(): self
    {
        return ProposalKind::Correction === $this->kind && null !== $this->relatedProposal ? $this->relatedProposal : $this;
    }

    /**
     * Names the work for the engineer: one message can have several proposals.
     */
    public function summary(): string
    {
        $work = $this;
        while (null !== $work->relatedProposal && !$work->namesItsWork()) {
            $work = $work->relatedProposal;
        }
        $name = $work->estimateLine->name ?? $work->description ?? 'робота без опису';
        if (null === $this->qty) {
            return $name;
        }

        return rtrim(\sprintf('%s, %s %s', $name, Decimal::format($this->qty), $work->estimateLine->unit ?? $this->unit ?? $work->unit));
    }

    /**
     * A correction often says only the quantity. A question with a reference is a correction to zero,
     * so its text is about another proposal.
     */
    private function namesItsWork(): bool
    {
        return null !== $this->estimateLine || (null !== $this->description && ProposalKind::Question !== $this->kind);
    }

    private static function alreadyDecided(): RuleViolation
    {
        return new RuleViolation(RuleCode::AlreadyDecided, 'Щодо цієї пропозиції вже є рішення.');
    }
}
