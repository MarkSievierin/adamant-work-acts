<?php

declare(strict_types=1);

namespace App\Tests\Application\Volume;

use App\Application\Volume\AcceptExtraWork;
use App\Application\Volume\AddProposal;
use App\Application\Volume\AgreeWithDuplicate;
use App\Application\Volume\ChangeConfirmedWork;
use App\Application\Volume\EditExtraWorkNote;
use App\Application\Volume\RejectProposal;
use App\Enum\ActStatus;
use App\Enum\ProposalKind;
use App\Rule\RuleCode;
use PHPUnit\Framework\Attributes\TestWith;

final class DecisionsTest extends VolumeTestCase
{
    public function testRejectedProposalAddsNothingAndStaysRejected(): void
    {
        $proposal = $this->proposal('m15', line: 5, qty: '12');

        $this->service(RejectProposal::class)($proposal);

        $this->assertProposalStatus('rejected', $proposal);
        $this->assertRefused(RuleCode::AlreadyDecided, fn () => $this->confirm($proposal));
        $this->assertRefused(RuleCode::AlreadyDecided, fn () => $this->service(RejectProposal::class)($proposal));
        $this->assertConfirmed(5, '0');
    }

    public function testRejectingConfirmedProposalRevokesItsVolume(): void
    {
        $proposal = $this->proposal('m05', line: 5, qty: '12');
        $this->confirm($proposal);

        $this->service(RejectProposal::class)($proposal);

        $this->assertConfirmed(5, '0');
        $this->assertProposalStatus('rejected', $proposal);
    }

    #[TestWith([ActStatus::Draft])]
    #[TestWith([ActStatus::Sent])]
    #[TestWith([ActStatus::Agreed])]
    public function testVolumeInAnActCannotBeRejected(ActStatus $actStatus): void
    {
        $proposal = $this->proposal('m05', line: 5, qty: '12');
        $this->confirm($proposal);
        $this->actHolds(5, '10', $actStatus);

        $violation = $this->assertRefused(RuleCode::BelowActs, fn () => $this->service(RejectProposal::class)($proposal));

        self::assertSame('10', $violation->details['in_acts']);
        $this->assertConfirmed(5, '12');
        $this->assertProposalStatus('confirmed', $proposal);
    }

    public function testVolumeOfCancelledActCanBeRejected(): void
    {
        $proposal = $this->proposal('m05', line: 5, qty: '12');
        $this->confirm($proposal);
        $this->actHolds(5, '10', ActStatus::Cancelled);

        $this->service(RejectProposal::class)($proposal);

        $this->assertConfirmed(5, '0');
    }

    public function testCorrectionOfConfirmedWorkIsNotRejected(): void
    {
        $original = $this->proposal('m05', line: 3, qty: '40');
        $correction = $this->proposal('m11', ProposalKind::Correction, qty: '35', related: $original);
        $this->confirm($original);
        $this->confirm($correction);

        $this->assertRefused(RuleCode::OtherDecisionConfirmed, fn () => $this->service(RejectProposal::class)($correction));

        $this->assertConfirmed(3, '35');
        $this->assertProposalStatus('confirmed', $correction);
    }

    public function testPendingCorrectionOfConfirmedWorkCanBeRejected(): void
    {
        $original = $this->proposal('m05', line: 3, qty: '40');
        $correction = $this->proposal('m11', ProposalKind::Correction, qty: '35', related: $original);
        $this->confirm($original);

        $this->service(RejectProposal::class)($correction);

        $this->assertConfirmed(3, '40');
    }

    public function testLastOfTwoCorrectionsIsRejectedOnlyAfterTheFirstOne(): void
    {
        $original = $this->proposal('m05', line: 3, qty: '40');
        $first = $this->proposal('m11', ProposalKind::Correction, qty: '35', related: $original);
        $second = $this->proposal('m12', ProposalKind::Correction, qty: '36', related: $original);
        $this->service(RejectProposal::class)($original);
        $this->confirm($first);
        $this->confirm($second);

        $this->assertRefused(RuleCode::OtherDecisionConfirmed, fn () => $this->service(RejectProposal::class)($second));
        $this->assertConfirmed(3, '36');

        $this->service(RejectProposal::class)($first);
        $this->assertConfirmed(3, '36');
        $this->service(RejectProposal::class)($second);
        $this->assertConfirmed(3, '0');
    }

    public function testDuplicateWaitsForTheOriginal(): void
    {
        $panel = $this->proposal('m12', line: 9, qty: '1');
        $duplicate = $this->proposal('m13', ProposalKind::Duplicate, line: 9, qty: '1', related: $panel);

        $violation = $this->assertRefused(RuleCode::OriginalPending, fn () => $this->service(AgreeWithDuplicate::class)($duplicate));

        self::assertSame(['message' => 'm12', 'proposal_id' => $panel], $violation->details);
        $this->assertProposalStatus('pending', $duplicate);
    }

    public function testDuplicateIsClosedWhenCorrectionHoldsTheVolume(): void
    {
        $original = $this->proposal('m05', line: 3, qty: '40');
        $correction = $this->proposal('m11', ProposalKind::Correction, qty: '35', related: $original);
        $this->service(RejectProposal::class)($original);
        $this->confirm($correction);

        $this->service(AgreeWithDuplicate::class)($this->proposal('m15', ProposalKind::Duplicate, line: 3, qty: '40', related: $original));
        $this->service(AgreeWithDuplicate::class)($this->proposal('m16', ProposalKind::Duplicate, line: 3, qty: '35', related: $correction));

        $this->assertConfirmed(3, '35');
    }

    public function testDuplicateOfRejectedCorrectionIsClosedWhenTheOriginalHoldsTheVolume(): void
    {
        $original = $this->proposal('m05', line: 3, qty: '40');
        $correction = $this->proposal('m11', ProposalKind::Correction, qty: '35', related: $original);
        $this->confirm($original);
        $this->service(RejectProposal::class)($correction);

        $this->service(AgreeWithDuplicate::class)($this->proposal('m16', ProposalKind::Duplicate, line: 3, qty: '35', related: $correction));

        $this->assertConfirmed(3, '40');
    }

    public function testCorrectionWithClosedDuplicateOfTheOriginalIsNotRejected(): void
    {
        $original = $this->proposal('m05', line: 3, qty: '40');
        $correction = $this->proposal('m11', ProposalKind::Correction, qty: '35', related: $original);
        $this->service(RejectProposal::class)($original);
        $this->confirm($correction);
        $ofOriginal = $this->proposal('m15', ProposalKind::Duplicate, line: 3, qty: '40', related: $original);
        $ofCorrection = $this->proposal('m16', ProposalKind::Duplicate, line: 3, qty: '35', related: $correction);
        $this->service(AgreeWithDuplicate::class)($ofOriginal);
        $this->service(AgreeWithDuplicate::class)($ofCorrection);

        $this->assertRefused(RuleCode::DuplicateClosed, fn () => $this->service(RejectProposal::class)($correction));
        $this->service(RejectProposal::class)($ofOriginal);
        $this->assertRefused(RuleCode::DuplicateClosed, fn () => $this->service(RejectProposal::class)($correction));
        $this->assertConfirmed(3, '35');

        $this->service(RejectProposal::class)($ofCorrection);
        $this->service(RejectProposal::class)($correction);
        $this->assertConfirmed(3, '0');
    }

    public function testOriginalCanBeRejectedWhenItsCorrectionBecameAnExtraWork(): void
    {
        $original = $this->proposal('m13', line: 6, qty: '4');
        $this->confirm($original);
        $correction = $this->proposal('m14', ProposalKind::Correction, qty: '3', related: $original, description: 'Інтернет-розетки', unit: 'шт');
        $this->service(AcceptExtraWork::class)($correction);

        $this->service(RejectProposal::class)($original);

        $this->assertConfirmed(6, '0');
    }

    public function testClosedDuplicateOfAnExtraWorkDoesNotBlockTheRejection(): void
    {
        $original = $this->proposal('m13', line: 6, qty: '4');
        $this->confirm($original);
        $correction = $this->proposal('m14', ProposalKind::Correction, qty: '3', related: $original, description: 'Інтернет-розетки', unit: 'шт');
        $this->service(AcceptExtraWork::class)($correction);
        $this->service(AgreeWithDuplicate::class)($this->proposal('m15', ProposalKind::Duplicate, qty: '3', related: $correction));

        $this->service(RejectProposal::class)($original);

        $this->assertConfirmed(6, '0');
    }

    public function testWorkWithClosedDuplicateIsNotRejected(): void
    {
        $panel = $this->proposal('m12', line: 9, qty: '1');
        $this->confirm($panel);
        $duplicate = $this->proposal('m13', ProposalKind::Duplicate, line: 9, qty: '1', related: $panel);
        $this->service(AgreeWithDuplicate::class)($duplicate);

        $violation = $this->assertRefused(RuleCode::DuplicateClosed, fn () => $this->service(RejectProposal::class)($panel));
        self::assertSame(['message' => 'm13', 'proposal_id' => $duplicate], $violation->details);
        $this->assertConfirmed(9, '1');

        $this->service(RejectProposal::class)($duplicate);
        $this->service(RejectProposal::class)($panel);
        $this->assertConfirmed(9, '0');
    }

    public function testWorkWithOtherDuplicatesCanBeRejected(): void
    {
        $original = $this->proposal('m05', line: 5, qty: '12');
        $this->confirm($original);
        $this->confirm($this->proposal('m15', ProposalKind::Duplicate, line: 5, qty: '12', related: $original));
        $this->proposal('m16', ProposalKind::Duplicate, line: 5, qty: '12', related: $original);
        $extra = $this->proposal('m17', ProposalKind::Duplicate, qty: '2', related: $original, description: 'Датчики руху', unit: 'шт');
        $this->service(AcceptExtraWork::class)($extra);

        $this->service(RejectProposal::class)($original);

        $this->assertConfirmed(5, '12');
    }

    public function testCountedDuplicateCanBeRejectedWhenTheOriginalIsConfirmed(): void
    {
        $original = $this->proposal('m05', line: 5, qty: '12');
        $this->confirm($original);
        $duplicate = $this->proposal('m15', ProposalKind::Duplicate, line: 5, qty: '12', related: $original);
        $this->confirm($duplicate);

        $this->service(RejectProposal::class)($duplicate);

        $this->assertConfirmed(5, '12');
    }

    public function testDuplicateOfAcceptedExtraWorkIsClosed(): void
    {
        $extra = $this->proposal('m18', ProposalKind::Extra, qty: '3', description: 'Датчики руху', unit: 'шт');
        $this->service(AcceptExtraWork::class)($extra);
        $duplicate = $this->proposal('m19', ProposalKind::Duplicate, qty: '3', related: $extra);

        $this->service(AgreeWithDuplicate::class)($duplicate);

        $this->assertProposalStatus('confirmed', $duplicate);
    }

    public function testDuplicateOfRejectedWorkIsNotClosed(): void
    {
        $panel = $this->proposal('m12', line: 9, qty: '1');
        $duplicate = $this->proposal('m13', ProposalKind::Duplicate, line: 9, qty: '1', related: $panel);
        $this->service(RejectProposal::class)($panel);

        $this->assertRefused(RuleCode::OriginalRejected, fn () => $this->service(AgreeWithDuplicate::class)($duplicate));

        $this->confirm($duplicate);
        $this->assertConfirmed(9, '1');
    }

    public function testAgreedDuplicateAddsNoVolume(): void
    {
        $panel = $this->proposal('m12', line: 9, qty: '1');
        $this->confirm($panel);
        $duplicate = $this->proposal('m13', ProposalKind::Duplicate, line: 9, qty: '1', related: $panel);

        $this->service(AgreeWithDuplicate::class)($duplicate);

        $this->assertConfirmed(9, '1');
        $this->assertProposalStatus('confirmed', $duplicate);
        $this->assertRefused(RuleCode::AlreadyDecided, fn () => $this->confirm($duplicate));
    }

    public function testOnlyDuplicateCanBeAgreedWith(): void
    {
        $proposal = $this->proposal('m03', line: 1, qty: '35');

        $this->assertRefused(RuleCode::NotDuplicate, fn () => $this->service(AgreeWithDuplicate::class)($proposal));
    }

    public function testConfirmedVolumeCannotBeReducedBelowTheActs(): void
    {
        $work = $this->confirmedWork($this->proposal('m01', line: 1, qty: '120'));
        $this->actHolds(1, '100');

        $violation = $this->assertRefused(RuleCode::BelowActs, fn () => $this->change($work, qty: '90'));
        self::assertSame('100', $violation->details['in_acts']);
        $this->assertConfirmed(1, '120');

        $this->change($work, qty: '100');
        $this->assertConfirmed(1, '100');
    }

    public function testConfirmedVolumeMovesToAnotherLine(): void
    {
        $work = $this->confirmedWork($this->proposal('m08', line: 2, qty: '45'));

        $this->change($work, line: 3);

        $this->assertConfirmed(2, '0');
        $this->assertConfirmed(3, '45');
    }

    public function testVolumeInAnActCannotBeMoved(): void
    {
        $work = $this->confirmedWork($this->proposal('m08', line: 2, qty: '45'));
        $this->actHolds(2, '45');

        $this->assertRefused(RuleCode::BelowActs, fn () => $this->change($work, line: 3));

        $this->assertConfirmed(2, '45');
        $this->assertConfirmed(3, '0');
    }

    public function testChangeAboveTheEstimateNeedsAnAcknowledgement(): void
    {
        $work = $this->confirmedWork($this->proposal('m12', line: 9, qty: '1'));

        $violation = $this->assertRefused(RuleCode::OverEstimate, fn () => $this->change($work, qty: '2'));
        self::assertSame('1', $violation->details['over_by']);

        $this->change($work, qty: '2', acknowledgedExcess: '1');
        $this->assertConfirmed(9, '2');
    }

    public function testMoveAboveTheEstimateNeedsAnAcknowledgement(): void
    {
        $this->confirm($this->proposal('m14', line: 3, qty: '150'));
        $work = $this->confirmedWork($this->proposal('m08', line: 2, qty: '45'));

        $violation = $this->assertRefused(RuleCode::OverEstimate, fn () => $this->change($work, line: 3));
        self::assertSame('35', $violation->details['over_by']);
        $this->assertConfirmed(2, '45');

        $this->change($work, line: 3, acknowledgedExcess: '35');
        $this->assertConfirmed(3, '195');
    }

    public function testRevokedVolumeCannotBeChanged(): void
    {
        $work = $this->confirmedWork($this->proposal('m08', line: 2, qty: '45'));
        $this->change($work, qty: '44');

        $this->assertRefused(RuleCode::AlreadyRevoked, fn () => $this->change($work, qty: '50'));

        $this->assertConfirmed(2, '44');
    }

    public function testAcceptedExtraWorkDoesNotTouchTheEstimate(): void
    {
        $proposal = $this->proposal('m18', ProposalKind::Extra, qty: '3', description: 'Датчики руху в коридорі', unit: 'шт');

        $extraWork = $this->service(AcceptExtraWork::class)($proposal, note: 'Ціну ще не узгоджено');

        self::assertSame(
            ['description' => 'Датчики руху в коридорі', 'unit' => 'шт', 'qty' => '3.000', 'note' => 'Ціну ще не узгоджено'],
            $this->connection->fetchAssociative('SELECT description, unit, qty, note FROM extra_work WHERE id = ?', [$extraWork]),
        );
        self::assertSame(0, $this->connection->fetchOne('SELECT count(*) FROM confirmed_work'));
        $this->assertRefused(RuleCode::AlreadyDecided, fn () => $this->confirm($proposal, line: 6, qty: '3'));
        $this->assertRefused(RuleCode::ExtraWorkAccepted, fn () => $this->service(RejectProposal::class)($proposal));

        $this->service(EditExtraWorkNote::class)($extraWork, 'Домовились: 450 грн за штуку');
        self::assertSame('Домовились: 450 грн за штуку', $this->connection->fetchOne('SELECT note FROM extra_work'));
    }

    public function testExtraWorkNeedsTheQuantityAndTheUnit(): void
    {
        $proposal = $this->proposal('m18', ProposalKind::Extra, description: 'Датчики руху');

        $this->assertRefused(RuleCode::Incomplete, fn () => $this->service(AcceptExtraWork::class)($proposal));

        $this->service(AcceptExtraWork::class)($proposal, unit: 'шт', qty: self::number('3'));
        self::assertSame(1, $this->connection->fetchOne('SELECT count(*) FROM extra_work'));
    }

    public function testQuantityOfExtraWorkAndHandMadeProposalIsPositive(): void
    {
        $proposal = $this->proposal('m18', ProposalKind::Extra, qty: '3', description: 'Датчики руху', unit: 'шт');
        $message = $this->message('m18');

        $this->assertRefused(RuleCode::InvalidQuantity, fn () => $this->service(AcceptExtraWork::class)($proposal, qty: self::number('0')));
        $this->assertRefused(RuleCode::InvalidQuantity, fn () => $this->service(AddProposal::class)($message, $this->lineId(6), self::number('-3')));
    }

    public function testEngineerAddsProposalByHand(): void
    {
        $proposal = $this->service(AddProposal::class)($this->message('m06'), $this->lineId(8), self::number('2'));

        self::assertNull($this->connection->fetchOne('SELECT extraction_run_id FROM proposal WHERE id = ?', [$proposal]));
        $this->assertConfirmed(8, '0');

        $this->confirm($proposal);
        $this->assertConfirmed(8, '2');
    }

    public function testEngineerAddsExtraWorkByHand(): void
    {
        $proposal = $this->service(AddProposal::class)($this->message('m18'), null, self::number('3'), 'шт', 'Датчики руху');

        $this->service(AcceptExtraWork::class)($proposal);

        self::assertSame('3.000', $this->connection->fetchOne('SELECT qty FROM extra_work'));
    }

    public function testHandMadeProposalNeedsTheLineOrTheDescription(): void
    {
        $message = $this->message('m18');

        $this->assertRefused(RuleCode::Incomplete, fn () => $this->service(AddProposal::class)($message, null, self::number('3'), 'шт', ' '));
    }

    private function confirmedWork(int $proposalId): int
    {
        $this->confirm($proposalId);

        return (int) $this->connection->fetchOne('SELECT id FROM confirmed_work WHERE proposal_id = ? AND revoked_at IS NULL', [$proposalId]);
    }

    private function change(int $work, ?int $line = null, ?string $qty = null, ?string $acknowledgedExcess = null): void
    {
        $this->service(ChangeConfirmedWork::class)(
            $work,
            null === $line ? null : $this->lineId($line),
            self::number($qty),
            self::number($acknowledgedExcess),
        );
    }
}
