<?php

declare(strict_types=1);

namespace App\Tests\Application\Extraction;

use App\Application\Volume\AcceptExtraWork;
use App\Application\Volume\AddProposal;
use App\Application\Volume\AgreeWithDuplicate;
use App\Application\Volume\RejectProposal;
use App\Rule\RuleCode;

/**
 * Corrections and duplicates. What matters is the volume that the engineer gets in the end.
 */
final class ReferencesTest extends ExtractionTestCase
{
    public function testCorrectionInTheSameAnswer(): void
    {
        [$m05, $m11] = [$this->pending('m05'), $this->pending('m11')];
        // The order in the answer does not matter.
        $this->model->willAnswer(self::answer([$m11 => [self::correction($m05.':2', 35)], $m05 => [self::work(2, 60), self::work(3, 40)]]));

        self::assertSame(2, $this->extract()->saved);

        [, $cable] = $this->proposalIds($m05);
        [$correction] = $this->proposalIds($m11);
        self::assertSame($cable, $this->related($correction));
        $this->confirm($cable);
        $this->confirm($correction);
        $this->assertConfirmed(3, '35');
    }

    public function testCorrectionOfASavedProposal(): void
    {
        [$cable] = $this->extracted('m05', self::work(3, 40));
        [$correction] = $this->extracted('m11', self::correction('p'.$cable, 35));

        self::assertSame($cable, $this->related($correction));
    }

    public function testCorrectedMessageWasNotSaved(): void
    {
        [$m05, $m11] = [$this->pending('m05'), $this->pending('m11')];
        $this->model->willAnswer(self::answer([$m05 => [self::work(3, 0)], $m11 => [self::correction($m05.':1', 35)]]));

        $result = $this->extract();

        self::assertSame(['m05', 'm11'], array_column($result->failures, 'externalId'));
        self::assertStringContainsString('m05', $result->failures[1]->reason);
        $this->assertMessage($m11, 'failed', null, 0);
    }

    public function testCorrectedMessageWasProcessedMeanwhile(): void
    {
        [$m05, $m11] = [$this->pending('m05'), $this->pending('m11')];
        $this->model->willAnswer(function () use ($m05, $m11): string {
            $this->service(AddProposal::class)($m05, $this->lineId(2), self::number('60'));

            return self::answer([$m05 => [self::work(3, 40)], $m11 => [self::correction($m05.':1', 35)]]);
        });

        $result = $this->extract();

        $this->assertRun($result->runId, 'invalid', [$m05 => 'skipped', $m11 => 'failed']);
    }

    public function testProposalThatTheMessageDoesNotHave(): void
    {
        [$m05, $m11] = [$this->pending('m05'), $this->pending('m11')];
        $this->model->willAnswer(self::answer([$m05 => [self::work(3, 40)], $m11 => [self::correction($m05.':2', 35)]]));

        $this->assertRun($this->extract()->runId, 'partial', [$m05 => 'saved', $m11 => 'failed']);
    }

    public function testReferenceToNoWork(): void
    {
        [$none] = $this->extracted('m07', ['kind' => 'none', 'reason' => 'Привезли матеріали']);
        [$m08, $m09] = [$this->pending('m08'), $this->pending('m09')];
        $this->model->willAnswer(self::answer([
            $m08 => [['kind' => 'duplicate', 'related' => 'p'.$none]],
            $m09 => [self::correction('p'.$none, 5)],
        ]));

        $this->assertRun($this->extract()->runId, 'invalid', [$m08 => 'failed', $m09 => 'failed']);
    }

    public function testTwoCorrectionsOfOneWork(): void
    {
        [$m05, $m11, $m12] = [$this->pending('m05'), $this->pending('m11'), $this->pending('m12')];
        $this->model->willAnswer(self::answer([
            $m05 => [self::work(3, 40)],
            $m11 => [self::correction($m05.':1', 35)],
            $m12 => [self::correction($m05.':1', 36)],
        ]));
        $this->extract();

        foreach ([$m05, $m11, $m12] as $message) {
            $this->confirm($this->proposalIds($message)[0]);
        }
        $this->assertConfirmed(3, '36');
    }

    public function testCorrectionOfACorrectionIsRefused(): void
    {
        [$m05, $m11, $m12] = [$this->pending('m05'), $this->pending('m11'), $this->pending('m12')];
        $this->model->willAnswer(self::answer([
            $m05 => [self::work(3, 40)],
            $m11 => [self::correction($m05.':1', 35)],
            $m12 => [self::correction($m11.':1', 36)],
        ]));
        $this->extract();
        $this->confirm($this->proposalIds($m05)[0]);
        $this->confirm($this->proposalIds($m11)[0]);

        $this->assertRefused(RuleCode::CorrectionOfCorrection, fn () => $this->confirm($this->proposalIds($m12)[0]));
        $this->assertConfirmed(3, '35');
    }

    /**
     * Nothing is decided when the answer is saved, so the system cannot know that the duplicate will be counted.
     */
    public function testCorrectionOfADuplicateThatIsCountedLater(): void
    {
        [$m05, $m06, $m11] = [$this->pending('m05'), $this->pending('m06'), $this->pending('m11')];
        $this->model->willAnswer(self::answer([
            $m05 => [self::work(5, 12)],
            $m06 => [['kind' => 'duplicate', 'related' => $m05.':1', 'line' => 5, 'qty' => 20]],
            $m11 => [self::correction($m06.':1', 10)],
        ]));
        $this->extract();

        foreach ([$m05, $m06, $m11] as $message) {
            $this->confirm($this->proposalIds($message)[0]);
        }
        $this->assertConfirmed(5, '22');
    }

    public function testCorrectionOfAClosedDuplicateIsRefused(): void
    {
        [$boxes] = $this->extracted('m05', self::work(5, 12));
        [$duplicate] = $this->extracted('m06', ['kind' => 'duplicate', 'related' => 'p'.$boxes, 'line' => 5, 'qty' => 12]);
        [$correction] = $this->extracted('m11', self::correction('p'.$duplicate, 10));
        $this->confirm($boxes);
        $this->service(AgreeWithDuplicate::class)($duplicate);

        $this->assertRefused(RuleCode::NothingToCorrect, fn () => $this->confirm($correction));
        $this->assertConfirmed(5, '12');
    }

    public function testCorrectionOfAnExtraWorkIsNotBilled(): void
    {
        [$m13, $m14, $m16] = [$this->pending('m13'), $this->pending('m14'), $this->pending('m16')];
        $this->model->willAnswer(self::answer([
            $m13 => [self::work(6, 4)],
            $m14 => [self::correction($m13.':1', 4)],
            $m16 => [self::correction($m14.':1', 3)],
        ]));
        $this->extract();
        $this->service(RejectProposal::class)($this->proposalIds($m13)[0]);
        $this->service(AcceptExtraWork::class)($this->proposalIds($m14)[0], 'Інтернет-розетки', 'шт');

        $this->assertRefused(RuleCode::CorrectionOfCorrection, fn () => $this->confirm($this->proposalIds($m16)[0]));
        $this->assertConfirmed(6, '0');
    }

    public function testDuplicateOfADuplicate(): void
    {
        [$panel] = $this->extracted('m12', self::work(9, 1));
        [$first] = $this->extracted('m13', ['kind' => 'duplicate', 'related' => 'p'.$panel]);
        [$second] = $this->extracted('m14', ['kind' => 'duplicate', 'related' => 'p'.$first]);

        self::assertSame($panel, $this->related($second));
    }

    public function testDuplicateOfACorrectionKeepsItsReference(): void
    {
        [$sockets] = $this->extracted('m13', self::work(6, 4));
        [$correction] = $this->extracted('m14', self::correction('p'.$sockets, 4));
        [$duplicate] = $this->extracted('m16', ['kind' => 'duplicate', 'related' => 'p'.$correction]);
        $this->service(RejectProposal::class)($sockets);
        $this->service(AcceptExtraWork::class)($correction, 'Інтернет-розетки', 'шт');

        $this->service(AgreeWithDuplicate::class)($duplicate);

        $this->assertProposalStatus('confirmed', $duplicate);
    }

    public function testCorrectionToZeroIsAQuestion(): void
    {
        [$boxes] = $this->extracted('m05', self::work(5, 12));
        $this->confirm($boxes);

        [$question] = $this->extracted('m11', ['reason' => 'Пише, що не ставили'] + self::correction('p'.$boxes, '0.000'));

        $row = $this->connection->fetchAssociative('SELECT kind, qty, related_proposal_id, reason, description FROM proposal WHERE id = ?', [$question]);
        self::assertIsArray($row);
        $text = array_pop($row);
        self::assertSame(['question', null, $boxes, 'Пише, що не ставили'], array_values($row));
        self::assertIsString($text);
        self::assertStringContainsString('m05', $text);
        self::assertStringContainsString('12 шт', $text);
        $this->assertConfirmed(5, '12');
    }

    public function testCorrectionAfterARejectedCorrectionToZero(): void
    {
        [$m05, $m11, $m12] = $this->workCorrectedToZeroAndThen(line: 3, qty: 40, corrected: 10);
        $this->confirm($this->proposalIds($m05)[0]);

        $this->assertRefused(RuleCode::OriginalPending, fn () => $this->confirm($this->proposalIds($m12)[0]));
        $this->service(RejectProposal::class)($this->proposalIds($m11)[0]);

        $this->assertRefused(RuleCode::CorrectionOfCorrection, fn () => $this->confirm($this->proposalIds($m12)[0]));
        $this->assertConfirmed(3, '40');
    }

    /**
     * The engineer answers the question with another work: the 12 boxes are right, but 5 sockets were forgotten.
     */
    public function testCorrectionOfAnAnsweredQuestion(): void
    {
        [$m05, $m11, $m12] = $this->workCorrectedToZeroAndThen(line: 5, qty: 12, corrected: 4);
        $this->confirm($this->proposalIds($m05)[0]);
        $this->confirm($this->proposalIds($m11)[0], line: 6, qty: '5');

        $this->confirm($this->proposalIds($m12)[0]);

        $this->assertConfirmed(6, '4');
        $this->assertConfirmed(5, '12');
    }

    /**
     * A usual question is not a correction to zero, so its correction brings the work itself.
     */
    public function testCorrectionOfARejectedQuestion(): void
    {
        [$question] = $this->extracted('m08', ['kind' => 'question', 'description' => 'Який кабель?', 'qty' => 45]);
        [$correction] = $this->extracted('m11', ['line' => 3] + self::correction('p'.$question, 50));
        $this->service(RejectProposal::class)($question);

        $this->confirm($correction);

        $this->assertConfirmed(3, '50');
    }

    public function testCorrectionToZeroNamesTheWorkOfACorrection(): void
    {
        [$boxes] = $this->extracted('m05', self::work(5, 12));
        [$correction] = $this->extracted('m11', self::correction('p'.$boxes, 10));
        [$question] = $this->extracted('m12', self::correction('p'.$correction, 0));

        self::assertStringContainsString(
            'm11 (Встановлення підрозетника в цеглу, 10 шт)',
            (string) $this->connection->fetchOne('SELECT description FROM proposal WHERE id = ?', [$question]),
        );
    }

    /**
     * @return array{int, int, int} the messages
     */
    private function workCorrectedToZeroAndThen(int $line, int $qty, int $corrected): array
    {
        [$m05, $m11, $m12] = [$this->pending('m05'), $this->pending('m11'), $this->pending('m12')];
        $this->model->willAnswer(self::answer([
            $m05 => [self::work($line, $qty)],
            $m11 => [self::correction($m05.':1', 0)],
            $m12 => [self::correction($m11.':1', $corrected)],
        ]));
        $this->extract();

        return [$m05, $m11, $m12];
    }
}
