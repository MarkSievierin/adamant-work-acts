<?php

declare(strict_types=1);

namespace App\Tests\Application\Extraction;

use App\Application\Volume\AgreeWithDuplicate;
use App\Application\Volume\RejectProposal;
use App\Rule\RuleCode;

/**
 * A duplicate may repeat a correction of a correction. It is still the same work,
 * so it must be found from the first message: otherwise the work is counted twice or lost.
 */
final class ChainsTest extends ExtractionTestCase
{
    public function testDuplicateOfASecondCorrectionIsAlreadyCounted(): void
    {
        [$work, $first, $second, $duplicate] = $this->chain(self::work(3, 40), ['correction', 1, 35], ['correction', 2, 36], ['duplicate', 3, 36]);
        $this->reject($work, $second);
        $this->confirm($duplicate, line: 3);

        $this->assertRefused(RuleCode::AlreadyCounted, fn () => $this->confirm($first));
        $this->assertConfirmed(3, '36');
    }

    public function testWorkWithAClosedDuplicateOfASecondCorrectionIsNotLost(): void
    {
        [$work, $first, $second, $duplicate] = $this->chain(self::work(3, 40), ['correction', 1, 35], ['correction', 2, 36], ['duplicate', 3, 36]);
        $this->reject($work);
        $this->confirm($first);
        $this->reject($second);
        $this->service(AgreeWithDuplicate::class)($duplicate);

        $this->assertRefused(RuleCode::DuplicateClosed, fn () => $this->reject($first));
        $this->assertConfirmed(3, '35');
    }

    public function testCorrectionOfADuplicateIsRepeated(): void
    {
        [$work, $duplicate, $corrected, $repeated, $correction] = $this->chain(
            self::work(3, 40), ['duplicate', 1, 40], ['correction', 2, 10], ['duplicate', 3, 10], ['correction', 1, 35],
        );
        $this->reject($work, $duplicate, $corrected);
        $this->confirm($repeated, line: 3);

        $this->assertRefused(RuleCode::AlreadyCounted, fn () => $this->confirm($correction));
        $this->assertConfirmed(3, '10');
    }

    public function testDuplicateOfACorrectionToZero(): void
    {
        [$work, $first, $question, $duplicate] = $this->chain(self::work(3, 40), ['correction', 1, 5], ['correction', 2, 0], ['duplicate', 3, 7]);
        $this->reject($question);
        $this->confirm($duplicate, line: 3);
        $this->reject($work);

        $this->assertRefused(RuleCode::AlreadyCounted, fn () => $this->confirm($first));
        $this->assertConfirmed(3, '7');
    }

    /**
     * The question is not a duplicate: the engineer has answered it with other work, 5 sockets.
     */
    public function testAnsweredQuestionDoesNotStopAnotherCorrection(): void
    {
        [$boxes, $question, $correction] = $this->chain(self::work(5, 12), ['correction', 1, 0], ['correction', 1, 10]);
        $this->reject($boxes);
        $this->confirm($question, line: 6, qty: '5');

        $this->confirm($correction);

        $this->assertConfirmed(5, '10');
        $this->assertConfirmed(6, '5');
    }

    public function testQuestionNamesTheWorkAtTheStartOfTheChain(): void
    {
        [, , , $question, $next] = $this->chain(self::work(5, 12), ['correction', 1, 10], ['correction', 2, 8], ['correction', 3, 0], ['correction', 4, 0]);

        self::assertStringContainsString('m03 (Встановлення підрозетника в цеглу, 8 шт)', $this->text($question));
        self::assertStringContainsString('m04 (Встановлення підрозетника в цеглу)', $this->text($next));
    }

    public function testQuestionNamesTheExtraWork(): void
    {
        [, , $question] = $this->chain(['kind' => 'extra', 'description' => 'Датчики руху', 'qty' => 3, 'unit' => 'шт'], ['correction', 1, 2], ['correction', 2, 0]);

        self::assertStringContainsString('m02 (Датчики руху, 2 шт)', $this->text($question));
    }

    /**
     * Everything comes in one answer, before the engineer has decided anything.
     *
     * @param array<string, mixed>    $work     of the message m01
     * @param array{string, int, int} ...$links kind, number of the message that it refers to, quantity
     *
     * @return list<int> one proposal of each message
     */
    private function chain(array $work, array ...$links): array
    {
        $messages = [$this->pending('m01')];
        $answer = [$messages[0] => [$work]];
        foreach ($links as $index => [$kind, $number, $qty]) {
            $messages[] = $message = $this->pending(\sprintf('m%02d', (int) $index + 2));
            $answer[$message] = [['kind' => $kind, 'related' => $messages[$number - 1].':1', 'qty' => $qty]];
        }
        $this->model->willAnswer(self::answer($answer));
        self::assertSame([], $this->extract()->failures);

        return array_map(fn (int $message) => $this->proposalIds($message)[0], $messages);
    }

    private function reject(int ...$proposals): void
    {
        foreach ($proposals as $proposal) {
            $this->service(RejectProposal::class)($proposal);
        }
    }

    private function text(int $proposal): string
    {
        return (string) $this->connection->fetchOne('SELECT description FROM proposal WHERE id = ?', [$proposal]);
    }
}
