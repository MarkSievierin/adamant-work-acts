<?php

declare(strict_types=1);

namespace App\Tests\Application\Volume;

use App\Application\Volume\ChangeConfirmedWork;
use App\Application\Volume\RejectProposal;
use App\Enum\ProposalKind;
use App\Rule\RuleCode;

/**
 * The model asks when it does not understand which work is meant, so the answer may be about counted work.
 */
final class QuestionOnCountedLineTest extends VolumeTestCase
{
    public function testACorrectionThatTheModelDidNotUnderstand(): void
    {
        $this->confirm($this->proposal('m05', line: 3, qty: '40'));
        $question = $this->question('m11', 3, '35');

        $violation = $this->assertRefused(RuleCode::LineCounted, fn () => $this->confirm($question));

        self::assertSame(['line_no' => 3, 'message' => 'm05', 'qty' => '40'], $violation->details);
        self::assertStringContainsString('40 м', $violation->getMessage());
        self::assertStringContainsString('m05', $violation->getMessage());
        $this->assertConfirmed(3, '40');
        $this->assertProposalStatus('pending', $question);

        $this->confirm($question, separateWork: true);
        $this->assertConfirmed(3, '75');
    }

    public function testAllCountedMessagesAreNamed(): void
    {
        $this->confirm($this->proposal('m05', line: 3, qty: '10'));
        $this->confirm($this->proposal('m05', line: 3, qty: '30'));
        $this->confirm($this->proposal('m14', line: 3, qty: '50.5'));

        $violation = $this->assertRefused(RuleCode::LineCounted, fn () => $this->confirm($this->question('m11', 3, '35')));

        self::assertSame(['line_no' => 3, 'message' => 'm05, m14', 'qty' => '90.5'], $violation->details);
    }

    public function testTheLineIsChosenByTheEngineer(): void
    {
        $this->confirm($this->proposal('m05', line: 2, qty: '60'));
        $question = $this->question('m08', null, '45');

        $this->assertRefused(RuleCode::LineCounted, fn () => $this->confirm($question, line: 2));

        $this->confirm($question, line: 3);
        $this->assertConfirmed(3, '45');
    }

    public function testTheEarlierWorkIsRejected(): void
    {
        $m05 = $this->proposal('m05', line: 3, qty: '40');
        $this->confirm($m05);
        $this->service(RejectProposal::class)($m05);

        $this->confirm($this->question('m11', 3, '35'));

        $this->assertConfirmed(3, '35');
    }

    public function testTheQuestionIsConfirmedFirst(): void
    {
        $m05 = $this->proposal('m05', line: 3, qty: '40');
        $this->confirm($this->question('m11', 3, '35'));

        $violation = $this->assertRefused(RuleCode::LineCounted, fn () => $this->confirm($m05));
        self::assertSame(['line_no' => 3, 'message' => 'm11', 'qty' => '35'], $violation->details);
        $this->assertConfirmed(3, '35');

        $this->confirm($m05, separateWork: true);
        $this->assertConfirmed(3, '75');
    }

    public function testEarlierWorkIsMovedToTheLineOfAQuestion(): void
    {
        $this->confirm($this->proposal('m05', line: 2, qty: '40'));
        $this->confirm($this->question('m11', 3, '35'));

        $this->assertRefused(RuleCode::LineCounted, fn () => $this->service(ChangeConfirmedWork::class)($this->workOn(2), $this->lineId(3)));

        $this->assertConfirmed(3, '35');
    }

    /**
     * m09 says: 6 sockets, and two of yesterday are redone.
     */
    public function testWorkAndAQuestionOfOneMessage(): void
    {
        $work = $this->proposal('m09', line: 6, qty: '6');
        $this->confirm($this->question('m09', 6, '2'));

        $this->assertRefused(RuleCode::LineCounted, fn () => $this->confirm($work));
    }

    public function testACorrectionOfAQuestionIsAskedAboutToo(): void
    {
        $this->confirm($this->proposal('m05', line: 3, qty: '40'));
        $question = $this->question('m11', 3, '35');
        $this->service(RejectProposal::class)($question);

        $this->assertRefused(RuleCode::LineCounted, fn () => $this->confirm($this->proposal('m12', ProposalKind::Correction, qty: '36', related: $question)));

        $this->assertConfirmed(3, '40');
    }

    public function testACorrectionReplacesTheAnswerOfAQuestion(): void
    {
        $this->confirm($this->proposal('m05', line: 3, qty: '40'));
        $question = $this->question('m08', null, '45');
        $this->confirm($question, line: 3, separateWork: true);

        $this->confirm($this->proposal('m12', ProposalKind::Correction, qty: '44', related: $question));

        $this->assertConfirmed(3, '84');
    }

    public function testLaterWorkIsNotAskedAbout(): void
    {
        $this->confirm($this->question('m11', 3, '35'));

        $this->confirm($this->proposal('m14', line: 3, qty: '100'));

        $this->assertConfirmed(3, '135');
    }

    public function testWorkWithoutQuestionsIsNotAskedAbout(): void
    {
        $this->confirm($this->proposal('m14', line: 3, qty: '100'));

        $this->confirm($this->proposal('m05', line: 3, qty: '40'));

        $this->assertConfirmed(3, '140');
    }

    public function testTheConsentDoesNotHideTheExcess(): void
    {
        $this->confirm($this->proposal('m05', line: 3, qty: '150'));

        $violation = $this->assertRefused(RuleCode::OverEstimate, fn () => $this->confirm($this->question('m11', 3, '35'), separateWork: true));

        self::assertSame('25', $violation->details['over_by']);
        $this->assertConfirmed(3, '150');
    }

    public function testAnAnsweredQuestionIsMovedToACountedLine(): void
    {
        $this->confirm($this->question('m08', 2, '45'));
        $this->confirm($this->proposal('m05', line: 3, qty: '40'));
        $work = $this->workOn(2);
        $change = $this->service(ChangeConfirmedWork::class);

        $this->assertRefused(RuleCode::LineCounted, fn () => $change($work, $this->lineId(3)));
        $this->assertConfirmed(3, '40');

        $change($work, $this->lineId(3), separateWork: true);
        $this->assertConfirmed(3, '85');
        $this->assertConfirmed(2, '0');
    }

    public function testTheQuantityOfAnAnsweredQuestionIsChanged(): void
    {
        $this->confirm($this->proposal('m05', line: 3, qty: '40'));
        $this->confirm($this->question('m11', 3, '35'), separateWork: true);
        $work = (int) $this->connection->fetchOne('SELECT max(id) FROM confirmed_work');

        $this->service(ChangeConfirmedWork::class)($work, qty: self::number('30'));

        $this->assertConfirmed(3, '70');
    }

    /**
     * The order of the chat matters here, so messages get their time from the number.
     */
    protected function message(string $externalId): int
    {
        $id = parent::message($externalId);
        $this->connection->update('chat_message', ['sent_at' => \sprintf('2026-12-03T10:%s:00+02:00', substr($externalId, 1))], ['id' => $id]);

        return $id;
    }

    private function question(string $message, ?int $line, string $qty): int
    {
        return $this->proposal($message, ProposalKind::Question, line: $line, qty: $qty);
    }

    private function workOn(int $line): int
    {
        return (int) $this->connection->fetchOne('SELECT id FROM confirmed_work WHERE revoked_at IS NULL AND estimate_line_id = ?', [$this->lineId($line)]);
    }
}
