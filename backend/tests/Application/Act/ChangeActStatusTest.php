<?php

declare(strict_types=1);

namespace App\Tests\Application\Act;

use App\Enum\ActStatus;
use App\Rule\RuleCode;
use PHPUnit\Framework\Attributes\DataProvider;

final class ChangeActStatusTest extends ActTestCase
{
    public function testEveryStepIsSavedWithItsTime(): void
    {
        $this->confirmed(1, '35');
        $act = $this->compose([1 => '35']);

        $this->changeStatus($act, ActStatus::Sent);
        $this->assertStatusAndTimes('sent', ['sent_at'], $act);

        $this->changeStatus($act, ActStatus::Agreed);
        $this->assertStatusAndTimes('agreed', ['sent_at', 'agreed_at'], $act);
        $this->assertAvailable(1, '0');
    }

    public function testDraftIsCancelled(): void
    {
        $this->confirmed(1, '35');
        $act = $this->compose([1 => '35']);

        $this->changeStatus($act, ActStatus::Cancelled);

        $this->assertStatusAndTimes('cancelled', ['cancelled_at'], $act);
        $this->assertAvailable(1, '35');
    }

    public function testSentActHoldsVolumeUntilItIsCancelled(): void
    {
        $this->confirmed(1, '35');
        $act = $this->compose([1 => '35']);
        $this->changeStatus($act, ActStatus::Sent);
        $this->assertAvailable(1, '0');

        $this->changeStatus($act, ActStatus::Cancelled);

        $this->assertStatusAndTimes('cancelled', ['sent_at', 'cancelled_at'], $act);
        $this->assertAvailable(1, '35');
    }

    /**
     * @param list<ActStatus> $path
     */
    #[DataProvider('provideForbiddenSteps')]
    public function testForbiddenStepChangesNothing(array $path, ActStatus $next): void
    {
        $this->confirmed(1, '35');
        $act = $this->compose([1 => '35']);
        $this->changeStatus($act, ...$path);
        $before = $this->document($act);

        $violation = $this->assertRefused(RuleCode::StatusNotAllowed, fn () => $this->changeStatus($act, $next));

        self::assertSame($before[0]['status'], $violation->details['status']);
        self::assertSame($before, $this->document($act));
    }

    /**
     * @return iterable<string, array{list<ActStatus>, ActStatus}>
     */
    public static function provideForbiddenSteps(): iterable
    {
        yield 'agree with a draft' => [[], ActStatus::Agreed];
        yield 'send twice' => [[ActStatus::Sent], ActStatus::Sent];
        yield 'cancel an agreed act' => [[ActStatus::Sent, ActStatus::Agreed], ActStatus::Cancelled];
        yield 'restore a cancelled act' => [[ActStatus::Cancelled], ActStatus::Draft];
        yield 'send a cancelled act' => [[ActStatus::Cancelled], ActStatus::Sent];
    }

    public function testUnknownAct(): void
    {
        $this->assertRefused(RuleCode::NotFound, fn () => $this->changeStatus(0, ActStatus::Sent));
    }

    /**
     * @param list<string> $filled
     */
    private function assertStatusAndTimes(string $status, array $filled, int $act): void
    {
        $document = $this->document($act)[0];

        self::assertSame($status, $document['status']);
        self::assertSame($filled, array_values(array_filter(['sent_at', 'agreed_at', 'cancelled_at'], static fn (string $time) => null !== $document[$time])));
    }
}
