<?php

declare(strict_types=1);

namespace App\Tests\Application\Volume;

use App\Application\Volume\AcceptExtraWork;
use App\Application\Volume\AgreeWithDuplicate;
use App\Application\Volume\RejectProposal;
use App\Enum\ProposalKind;
use App\Rule\RuleCode;

final class ConfirmProposalTest extends VolumeTestCase
{
    public function testConfirmsAsProposed(): void
    {
        $proposal = $this->proposal('m03', line: 1, qty: '35');

        $this->confirm($proposal);

        $this->assertConfirmed(1, '35');
        $this->assertProposalStatus('confirmed', $proposal);
    }

    public function testConfirmsWithCorrectedLineAndQuantity(): void
    {
        $proposal = $this->proposal('m05', line: 2, qty: '40');

        $this->confirm($proposal, line: 3, qty: '38.5');

        $this->assertConfirmed(2, '0');
        $this->assertConfirmed(3, '38.5');
        self::assertSame(
            ['estimate_line_id' => $this->lineId(2), 'qty' => '40.000'],
            $this->connection->fetchAssociative('SELECT estimate_line_id, qty FROM proposal WHERE id = ?', [$proposal]),
            'The proposal keeps what the model said',
        );
    }

    public function testRefusesSecondConfirmation(): void
    {
        $proposal = $this->proposal('m03', line: 1, qty: '35');
        $this->confirm($proposal);

        $this->assertRefused(RuleCode::AlreadyDecided, fn () => $this->confirm($proposal));

        $this->assertConfirmed(1, '35');
    }

    public function testExcessOverTheEstimateMustBeAcknowledgedExactly(): void
    {
        $this->confirm($this->proposal('m05', line: 3, qty: '35'));
        $proposal = $this->proposal('m14', line: 3, qty: '150');

        $violation = $this->assertRefused(RuleCode::OverEstimate, fn () => $this->confirm($proposal));
        self::assertSame('25', $violation->details['over_by']);
        $this->assertRefused(RuleCode::OverEstimate, fn () => $this->confirm($proposal, acknowledgedExcess: '24'));
        $this->assertRefused(RuleCode::OverEstimate, fn () => $this->confirm($proposal, acknowledgedExcess: '26'));
        $this->assertConfirmed(3, '35');
        $this->assertProposalStatus('pending', $proposal);

        $this->confirm($proposal, acknowledgedExcess: '25');

        $this->assertConfirmed(3, '185');
        self::assertSame('25.000', $this->connection->fetchOne('SELECT over_estimate_qty FROM confirmed_work WHERE proposal_id = ?', [$proposal]));
    }

    public function testExactlyTheEstimateNeedsNoAcknowledgement(): void
    {
        $this->confirm($this->proposal('m19', line: 7, qty: '16'));

        $this->assertConfirmed(7, '16');
    }

    public function testQuestionNeedsTheLineAndTheQuantity(): void
    {
        $proposal = $this->proposal('m08', ProposalKind::Question, qty: '45');

        $this->assertRefused(RuleCode::Incomplete, fn () => $this->confirm($proposal));
        $this->assertProposalStatus('pending', $proposal);

        $this->confirm($proposal, line: 3);

        $this->assertConfirmed(3, '45');
    }

    public function testRefusesQuantityThatIsNotPositive(): void
    {
        $proposal = $this->proposal('m03', line: 1, qty: '35');

        $this->assertRefused(RuleCode::InvalidQuantity, fn () => $this->confirm($proposal, qty: '0'));
        $this->assertRefused(RuleCode::InvalidQuantity, fn () => $this->confirm($proposal, qty: '-5'));

        $this->assertConfirmed(1, '0');
    }

    public function testCorrectionReplacesConfirmedQuantityAndKeepsTheHistory(): void
    {
        $original = $this->proposal('m05', line: 3, qty: '40');
        $correction = $this->proposal('m11', ProposalKind::Correction, qty: '35', related: $original);
        $this->confirm($original);

        $this->confirm($correction);

        $this->assertConfirmed(3, '35');
        $this->assertProposalStatus('confirmed', $correction);
        self::assertSame(
            [['qty' => '40.000', 'revoked' => true], ['qty' => '35.000', 'revoked' => false]],
            $this->connection->fetchAllAssociative('SELECT qty, revoked_at IS NOT NULL AS revoked FROM confirmed_work ORDER BY id'),
        );
    }

    public function testCorrectionKeepsTheLineChosenByTheEngineer(): void
    {
        $original = $this->proposal('m05', line: 2, qty: '40');
        $correction = $this->proposal('m11', ProposalKind::Correction, line: 2, qty: '35', related: $original);
        $this->confirm($original, line: 3);

        $this->confirm($correction);

        $this->assertConfirmed(2, '0');
        $this->assertConfirmed(3, '35');
    }

    public function testCorrectionWaitsForTheOriginal(): void
    {
        $original = $this->proposal('m05', line: 3, qty: '40');
        $correction = $this->proposal('m11', ProposalKind::Correction, line: 3, qty: '35', related: $original);

        $violation = $this->assertRefused(RuleCode::OriginalPending, fn () => $this->confirm($correction));

        self::assertSame(['message' => 'm05', 'proposal_id' => $original], $violation->details);
        self::assertStringContainsString('Прокладання кабелю 3×2,5 у штробі, 40 м', $violation->getMessage());
        $this->assertConfirmed(3, '0');
    }

    public function testCorrectionOfRejectedOriginalCountsOnItsOwn(): void
    {
        $original = $this->proposal('m05', line: 3, qty: '40');
        $correction = $this->proposal('m11', ProposalKind::Correction, line: 3, qty: '35', related: $original);
        $this->service(RejectProposal::class)($original);

        $this->confirm($correction);

        $this->assertConfirmed(3, '35');
        $this->assertRefused(RuleCode::AlreadyDecided, fn () => $this->confirm($original));
        $this->assertConfirmed(3, '35');
    }

    public function testRejectingTheOriginalKeepsTheCorrectedVolume(): void
    {
        $original = $this->proposal('m05', line: 3, qty: '40');
        $correction = $this->proposal('m11', ProposalKind::Correction, qty: '35', related: $original);
        $this->confirm($original);
        $this->confirm($correction);

        $this->service(RejectProposal::class)($original);

        $this->assertConfirmed(3, '35');
        $this->service(RejectProposal::class)($correction);
        $this->assertConfirmed(3, '0');
    }

    public function testSecondCorrectionOfRejectedOriginalReplacesTheFirstOne(): void
    {
        $original = $this->proposal('m05', line: 3, qty: '40');
        $this->service(RejectProposal::class)($original);
        $this->confirm($this->proposal('m11', ProposalKind::Correction, line: 3, qty: '35', related: $original));

        $this->confirm($this->proposal('m12', ProposalKind::Correction, line: 3, qty: '36', related: $original));

        $this->assertConfirmed(3, '36');
    }

    public function testCorrectionWithoutLineOfRejectedOriginalTakesItsLine(): void
    {
        $original = $this->proposal('m05', line: 3, qty: '40');
        $this->service(RejectProposal::class)($original);

        $this->confirm($this->proposal('m11', ProposalKind::Correction, qty: '35', related: $original));

        $this->assertConfirmed(3, '35');
    }

    public function testCorrectionMovesTheVolumeToAnotherLine(): void
    {
        $original = $this->proposal('m05', line: 3, qty: '40');
        $this->confirm($original);

        $this->confirm($this->proposal('m11', ProposalKind::Correction, line: 2, qty: '40', related: $original));

        $this->assertConfirmed(3, '0');
        $this->assertConfirmed(2, '40');
    }

    public function testCorrectionsOfDifferentWorksOfOneMessageAreSeparate(): void
    {
        $cable = $this->proposal('m05', line: 3, qty: '40');
        $boxes = $this->proposal('m05', line: 5, qty: '12');
        $this->confirm($cable);
        $this->confirm($boxes);

        $this->confirm($this->proposal('m11', ProposalKind::Correction, qty: '35', related: $cable));

        $this->assertConfirmed(3, '35');
        $this->assertConfirmed(5, '12');
    }

    public function testCorrectionDoesNotTouchDuplicateCountedAsVolume(): void
    {
        $original = $this->proposal('m05', line: 5, qty: '12');
        $this->confirm($original);
        $this->confirm($this->proposal('m15', ProposalKind::Duplicate, line: 5, qty: '12', related: $original));

        $this->confirm($this->proposal('m16', ProposalKind::Correction, qty: '10', related: $original));

        $this->assertConfirmed(5, '22');
    }

    public function testCorrectionOfAgreedDuplicateIsRefused(): void
    {
        $original = $this->proposal('m05', line: 3, qty: '40');
        $this->confirm($original);
        $duplicate = $this->proposal('m15', ProposalKind::Duplicate, line: 3, qty: '40', related: $original);
        $this->service(AgreeWithDuplicate::class)($duplicate);

        $this->assertRefused(
            RuleCode::NothingToCorrect,
            fn () => $this->confirm($this->proposal('m16', ProposalKind::Correction, line: 3, qty: '35', related: $duplicate)),
        );

        $this->assertConfirmed(3, '40');
    }

    public function testCorrectionOfRejectedDuplicateIsRefused(): void
    {
        $original = $this->proposal('m05', line: 3, qty: '40');
        $this->confirm($original);
        $duplicate = $this->proposal('m15', ProposalKind::Duplicate, line: 3, qty: '40', related: $original);
        $this->service(RejectProposal::class)($duplicate);

        $this->assertRefused(
            RuleCode::NothingToCorrect,
            fn () => $this->confirm($this->proposal('m16', ProposalKind::Correction, line: 3, qty: '35', related: $duplicate)),
        );

        $this->assertConfirmed(3, '40');
    }

    public function testCorrectionIsRefusedWhenDuplicateOfRejectedOriginalHoldsTheVolume(): void
    {
        $original = $this->proposal('m05', line: 3, qty: '40');
        $duplicate = $this->proposal('m15', ProposalKind::Duplicate, line: 3, qty: '40', related: $original);
        $correction = $this->proposal('m11', ProposalKind::Correction, qty: '35', related: $original);
        $this->service(RejectProposal::class)($original);
        $this->confirm($duplicate);

        $violation = $this->assertRefused(RuleCode::AlreadyCounted, fn () => $this->confirm($correction));
        self::assertSame(['message' => 'm15', 'proposal_id' => $duplicate], $violation->details);
        $this->assertConfirmed(3, '40');

        // The duplicate may have its own correction, which holds the volume then.
        $correctionOfDuplicate = $this->proposal('m16', ProposalKind::Correction, qty: '38', related: $duplicate);
        $this->confirm($correctionOfDuplicate);
        $violation = $this->assertRefused(RuleCode::AlreadyCounted, fn () => $this->confirm($correction));
        self::assertSame(['message' => 'm16', 'proposal_id' => $correctionOfDuplicate], $violation->details);
        $this->assertConfirmed(3, '38');
    }

    public function testCorrectionOfAcceptedExtraWorkIsRefused(): void
    {
        $extra = $this->proposal('m18', ProposalKind::Extra, qty: '3', description: 'Датчики руху', unit: 'шт');
        $this->service(AcceptExtraWork::class)($extra);

        $this->assertRefused(
            RuleCode::NothingToCorrect,
            fn () => $this->confirm($this->proposal('m19', ProposalKind::Correction, qty: '4', related: $extra), line: 6),
        );

        $this->assertConfirmed(6, '0');
    }

    public function testSecondCorrectionReplacesTheFirstOne(): void
    {
        $original = $this->proposal('m05', line: 3, qty: '40');
        $this->confirm($original);
        $this->confirm($this->proposal('m11', ProposalKind::Correction, qty: '35', related: $original));

        $this->confirm($this->proposal('m11', ProposalKind::Correction, qty: '36', related: $original));

        $this->assertConfirmed(3, '36');
    }

    public function testCorrectionOfCorrectionIsRefused(): void
    {
        $original = $this->proposal('m05', line: 3, qty: '40');
        $first = $this->proposal('m11', ProposalKind::Correction, qty: '35', related: $original);
        $this->confirm($original);
        $this->confirm($first);

        $this->assertRefused(
            RuleCode::CorrectionOfCorrection,
            fn () => $this->confirm($this->proposal('m12', ProposalKind::Correction, line: 3, qty: '36', related: $first)),
        );

        $this->assertConfirmed(3, '35');
    }

    public function testCorrectionCannotGoBelowTheActs(): void
    {
        $original = $this->proposal('m05', line: 3, qty: '40');
        $correction = $this->proposal('m11', ProposalKind::Correction, qty: '35', related: $original);
        $this->confirm($original);
        $this->actHolds(3, '38');

        $this->assertRefused(RuleCode::BelowActs, fn () => $this->confirm($correction));

        $this->assertConfirmed(3, '40');
    }

    public function testDuplicateIsCountedOnlyAfterTheOriginalIsDecided(): void
    {
        $original = $this->proposal('m05', line: 3, qty: '40');
        $duplicate = $this->proposal('m15', ProposalKind::Duplicate, line: 3, qty: '40', related: $original);

        $violation = $this->assertRefused(RuleCode::OriginalPending, fn () => $this->confirm($duplicate));

        self::assertSame(['message' => 'm05', 'proposal_id' => $original], $violation->details);
        $this->assertConfirmed(3, '0');
        $this->assertProposalStatus('pending', $duplicate);
    }

    public function testDuplicateCanBeCountedAsVolume(): void
    {
        $original = $this->proposal('m05', line: 5, qty: '12');
        $this->confirm($original);
        $duplicate = $this->proposal('m15', ProposalKind::Duplicate, line: 5, qty: '12', related: $original);

        $this->confirm($duplicate);

        $this->assertConfirmed(5, '24');
    }

    public function testRefusesLineOfAnotherEstimate(): void
    {
        $proposal = $this->proposal('m03', line: 1, qty: '35');
        $this->connection->insert('estimate', ['object_name' => 'Other', 'currency' => 'UAH', 'vat_rate' => '0.20']);
        $this->connection->insert('estimate_line', ['estimate_id' => $this->connection->lastInsertId(), 'line_no' => 99, 'name' => 'Other', 'unit' => 'м', 'qty' => '1', 'price' => '1']);

        $this->assertRefused(RuleCode::NotFound, fn () => $this->confirm($proposal, line: 99));
    }
}
