<?php

declare(strict_types=1);

namespace App\Tests\Application\Volume;

use App\Application\Volume\ChangeConfirmedWork;
use App\Application\Volume\RejectProposal;
use App\Enum\ProposalKind;
use App\Rule\RuleCode;

/**
 * A forward repeats the text of its original, so both must not be counted without a question.
 */
final class ForwardedVolumeTest extends VolumeTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->forward('m15', 'm05');
    }

    public function testForwardIsCountedFirst(): void
    {
        $this->confirm($this->proposal('m15', line: 3, qty: '40'));
        $original = $this->proposal('m05', line: 3, qty: '40');

        $violation = $this->assertRefused(RuleCode::ForwardCounted, fn () => $this->confirm($original));

        self::assertSame(['line_no' => 3, 'message' => 'm15', 'qty' => '40'], $violation->details);
        self::assertStringContainsString('m15', $violation->getMessage());
        self::assertStringContainsString('40 м', $violation->getMessage());
        $this->assertConfirmed(3, '40');
        $this->assertProposalStatus('pending', $original);
    }

    public function testOriginalIsCountedFirst(): void
    {
        $this->confirm($this->proposal('m05', line: 3, qty: '40'));

        $violation = $this->assertRefused(RuleCode::ForwardCounted, fn () => $this->confirm($this->proposal('m15', line: 3, qty: '40')));

        self::assertSame('m05', $violation->details['message']);
        $this->assertConfirmed(3, '40');
    }

    public function testTwoForwardsOfOneOriginal(): void
    {
        $this->forward('m16', 'm05');
        $this->confirm($this->proposal('m15', line: 3, qty: '40'));

        $violation = $this->assertRefused(RuleCode::ForwardCounted, fn () => $this->confirm($this->proposal('m16', line: 3, qty: '40')));

        self::assertSame('m15', $violation->details['message']);
        $this->assertConfirmed(3, '40');
    }

    public function testSeparateWork(): void
    {
        $this->confirm($this->proposal('m15', line: 3, qty: '40'));

        $this->confirm($this->proposal('m05', line: 3, qty: '40'), separateWork: true);

        $this->assertConfirmed(3, '80');
    }

    public function testSeparateWorkDoesNotHideTheExcess(): void
    {
        $this->confirm($this->proposal('m15', line: 3, qty: '100'));
        $original = $this->proposal('m05', line: 3, qty: '100');

        $violation = $this->assertRefused(RuleCode::OverEstimate, fn () => $this->confirm($original, separateWork: true));
        self::assertSame('40', $violation->details['over_by']);

        $this->confirm($original, acknowledgedExcess: '40', separateWork: true);
        $this->assertConfirmed(3, '200');
    }

    public function testAnotherLine(): void
    {
        $this->confirm($this->proposal('m15', line: 3, qty: '40'));

        $this->confirm($this->proposal('m05', line: 2, qty: '60'));

        $this->assertConfirmed(2, '60');
    }

    public function testTwoWorksOfOneMessageOnOneLine(): void
    {
        $this->confirm($this->proposal('m05', line: 3, qty: '40'));
        $this->confirm($this->proposal('m05', line: 3, qty: '10'));

        $this->assertConfirmed(3, '50');
    }

    public function testTwoWorksOfOneForwardOnOneLine(): void
    {
        $this->confirm($this->proposal('m15', line: 3, qty: '40'));
        $this->confirm($this->proposal('m15', line: 3, qty: '10'));

        $this->assertConfirmed(3, '50');
    }

    public function testRejectedForwardDoesNotMatter(): void
    {
        $forward = $this->proposal('m15', line: 3, qty: '40');
        $this->confirm($forward);
        $this->service(RejectProposal::class)($forward);

        $this->confirm($this->proposal('m05', line: 3, qty: '40'));

        $this->assertConfirmed(3, '40');
    }

    public function testCorrectionOfCountedVolumeAddsNothing(): void
    {
        $original = $this->proposal('m05', line: 3, qty: '40');
        $this->confirm($original);
        $this->confirm($this->proposal('m15', line: 3, qty: '40'), separateWork: true);

        $this->confirm($this->proposal('m11', ProposalKind::Correction, qty: '35', related: $original));

        $this->assertConfirmed(3, '75');
    }

    public function testCorrectionOfARejectedOriginal(): void
    {
        $original = $this->proposal('m05', line: 3, qty: '40');
        $this->service(RejectProposal::class)($original);
        $this->confirm($this->proposal('m15', line: 3, qty: '40'));

        $correction = $this->proposal('m11', ProposalKind::Correction, qty: '35', related: $original);
        $this->assertRefused(RuleCode::ForwardCounted, fn () => $this->confirm($correction));

        $this->assertConfirmed(3, '40');
    }

    public function testForwardOfCorrectedWork(): void
    {
        $original = $this->proposal('m05', line: 3, qty: '40');
        $this->confirm($original);
        $this->confirm($this->proposal('m11', ProposalKind::Correction, qty: '35', related: $original));

        $violation = $this->assertRefused(RuleCode::ForwardCounted, fn () => $this->confirm($this->proposal('m15', line: 3, qty: '40')));

        self::assertSame(['line_no' => 3, 'message' => 'm05', 'qty' => '35'], $violation->details);
        $this->assertConfirmed(3, '35');
    }

    public function testVolumeIsMovedToTheLineOfTheForward(): void
    {
        $this->confirm($this->proposal('m15', line: 3, qty: '40'));
        $this->confirm($this->proposal('m05', line: 2, qty: '40'));
        $work = (int) $this->connection->fetchOne('SELECT id FROM confirmed_work WHERE estimate_line_id = ?', [$this->lineId(2)]);
        $change = $this->service(ChangeConfirmedWork::class);

        $this->assertRefused(RuleCode::ForwardCounted, fn () => $change($work, $this->lineId(3)));
        $this->assertConfirmed(3, '40');

        $change($work, $this->lineId(3), separateWork: true);
        $this->assertConfirmed(3, '80');
        $this->assertConfirmed(2, '0');
    }

    public function testForwardOfACorrection(): void
    {
        $this->forward('m16', 'm11');
        $original = $this->proposal('m05', line: 3, qty: '40');
        $this->confirm($original);
        $this->confirm($this->proposal('m11', ProposalKind::Correction, qty: '35', related: $original));

        $violation = $this->assertRefused(RuleCode::ForwardCounted, fn () => $this->confirm($this->proposal('m16', line: 3, qty: '35')));

        self::assertSame(['line_no' => 3, 'message' => 'm11', 'qty' => '35'], $violation->details);
        $this->assertConfirmed(3, '35');
    }

    public function testCorrectionAfterItsForwardWhenTheOriginalIsRejected(): void
    {
        $this->forward('m16', 'm11');
        $original = $this->proposal('m05', line: 3, qty: '40');
        $this->service(RejectProposal::class)($original);
        $this->confirm($this->proposal('m16', line: 3, qty: '35'));

        $correction = $this->proposal('m11', ProposalKind::Correction, qty: '35', related: $original);
        $this->assertRefused(RuleCode::ForwardCounted, fn () => $this->confirm($correction));

        $this->assertConfirmed(3, '35');
    }

    /**
     * The correction replaces volume here, but its own text is already counted once more.
     */
    public function testCorrectionAfterItsForwardWhenTheOriginalIsConfirmed(): void
    {
        $this->forward('m16', 'm11');
        $original = $this->proposal('m05', line: 3, qty: '40');
        $this->confirm($original);
        $forward = $this->proposal('m16', line: 3, qty: '35');
        $this->confirm($forward);
        $correction = $this->proposal('m11', ProposalKind::Correction, qty: '35', related: $original);

        $violation = $this->assertRefused(RuleCode::ForwardCounted, fn () => $this->confirm($correction));
        self::assertSame('m16', $violation->details['message']);

        $this->service(RejectProposal::class)($forward);
        $this->confirm($correction);
        $this->assertConfirmed(3, '35');
    }

    public function testCorrectedVolumeIsMovedToTheLineOfTheForward(): void
    {
        $original = $this->proposal('m05', line: 2, qty: '40');
        $this->confirm($original);
        $this->confirm($this->proposal('m11', ProposalKind::Correction, qty: '35', related: $original));
        $this->confirm($this->proposal('m15', line: 3, qty: '40'));
        $work = (int) $this->connection->fetchOne('SELECT id FROM confirmed_work WHERE revoked_at IS NULL AND estimate_line_id = ?', [$this->lineId(2)]);

        $this->assertRefused(RuleCode::ForwardCounted, fn () => $this->service(ChangeConfirmedWork::class)($work, $this->lineId(3)));

        $this->assertConfirmed(3, '40');
        $this->assertConfirmed(2, '35');
    }

    public function testCorrectionThatReplacesTheVolumeOfItsOwnForward(): void
    {
        $this->forward('m16', 'm11');
        $forward = $this->proposal('m16', line: 3, qty: '40');
        $this->confirm($forward);

        $this->confirm($this->proposal('m11', ProposalKind::Correction, qty: '35', related: $forward));

        $this->assertConfirmed(3, '35');
    }

    public function testQuantityOfSeparateWorkIsChangedWithoutAQuestion(): void
    {
        $this->confirm($this->proposal('m05', line: 3, qty: '40'));
        $forward = $this->proposal('m15', line: 3, qty: '40');
        $this->confirm($forward, separateWork: true);

        $work = (int) $this->connection->fetchOne('SELECT id FROM confirmed_work WHERE proposal_id = ?', [$forward]);
        $this->service(ChangeConfirmedWork::class)($work, null, self::number('30'));

        $this->assertConfirmed(3, '70');
    }

    /**
     * As the import saves it. The link is not needed: the original may be unknown.
     */
    private function forward(string $forward, string $original): void
    {
        $text = 'Текст '.$original;
        $originalId = $this->message($original);
        $this->connection->update('chat_message', ['text' => $text], ['id' => $originalId]);
        $this->connection->executeStatement(
            "UPDATE chat_message SET text = ?, forwarded_from = (SELECT jsonb_build_object('author', author, 'sent_at', to_char(sent_at AT TIME ZONE 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS\"Z\"')) FROM chat_message WHERE id = ?) WHERE id = ?",
            [$text, $originalId, $this->message($forward)],
        );
    }
}
