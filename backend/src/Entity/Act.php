<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ActStatus;
use App\Number\Decimal;
use App\Rule\Money;
use App\Rule\Quantity;
use App\Rule\RuleCode;
use App\Rule\RuleViolation;
use BcMath\Number;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * An act of completed work for the customer. It is created with all its lines and calculates
 * its amounts itself. The totals are stored, because they are a part of the document and must
 * not change after it is created.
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

    #[ORM\Column(type: Types::NUMBER, precision: 5, scale: Decimal::RATE_SCALE)]
    public private(set) Number $vatRate;

    #[ORM\Column(type: Types::NUMBER, precision: 14, scale: Decimal::MONEY_SCALE)]
    public private(set) Number $totalWithoutVat;

    #[ORM\Column(type: Types::NUMBER, precision: 14, scale: Decimal::MONEY_SCALE)]
    public private(set) Number $vat;

    #[ORM\Column(type: Types::NUMBER, precision: 14, scale: Decimal::MONEY_SCALE)]
    public private(set) Number $totalWithVat;

    #[ORM\Column(length: 16)]
    public private(set) ActStatus $status = ActStatus::Draft;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $sentAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $agreedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public private(set) ?\DateTimeImmutable $cancelledAt = null;

    /**
     * @param list<array{line: EstimateLine, qty: Number}> $taken in the order of the document
     */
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
        array $taken,
        #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
        public private(set) \DateTimeImmutable $createdAt,
    ) {
        // The time is not a part of the period: the database stores dates only.
        if ($dateFrom->format('Y-m-d') > $dateTo->format('Y-m-d')) {
            throw new RuleViolation(RuleCode::InvalidPeriod, 'Період акта закінчується раніше, ніж починається.');
        }
        if ([] === $taken) {
            throw new RuleViolation(RuleCode::EmptyAct, 'В акті має бути хоча б один рядок.');
        }

        $this->lines = new ArrayCollection();
        $total = new Number(0);
        foreach ($taken as $index => ['line' => $line, 'qty' => $qty]) {
            $this->assertCanBeAdded($line, $qty);
            $actLine = new ActLine($this, $line, $index + 1, $qty);
            $this->lines->add($actLine);
            $total += $actLine->amount;
        }

        $this->vatRate = $estimate->vatRate;
        $this->totalWithoutVat = $total;
        $this->vat = ($total * $this->vatRate)->round(Decimal::MONEY_SCALE, \RoundingMode::HalfAwayFromZero);
        $this->totalWithVat = $total + $this->vat;
        // No other amount of the act is larger.
        if ($this->totalWithVat >= Money::limit()) {
            throw new RuleViolation(RuleCode::TotalTooLarge, 'Сума акта завелика. Перевірте кількість і ціни.');
        }
    }

    public function changeStatus(ActStatus $next, \DateTimeImmutable $now): void
    {
        if (!$this->status->canChangeTo($next)) {
            throw new RuleViolation(
                RuleCode::StatusNotAllowed,
                \sprintf('Акт № %d має статус «%s». Змінити його на «%s» не можна.', $this->number, $this->status->label(), $next->label()),
                ['number' => $this->number, 'status' => $this->status->value],
            );
        }

        $this->status = $next;
        match ($next) {
            ActStatus::Sent => $this->sentAt = $now,
            ActStatus::Agreed => $this->agreedAt = $now,
            ActStatus::Cancelled => $this->cancelledAt = $now,
            ActStatus::Draft => throw new \LogicException('An act never returns to a draft.'),
        };
    }

    private function assertCanBeAdded(EstimateLine $line, Number $qty): void
    {
        Quantity::assertValid($qty, $line->lineNo);
        if ($this->lines->exists(static fn (int $key, ActLine $added) => $added->estimateLine === $line)) {
            throw new RuleViolation(
                RuleCode::RepeatedLine,
                \sprintf('Рядок %d вказано в акті двічі.', $line->lineNo),
                ['line_no' => $line->lineNo],
            );
        }
    }
}
