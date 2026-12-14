<?php

declare(strict_types=1);

namespace App\Tests\Api;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The engineer works with the chat of the task, only through the API. The answer of the model is written by hand.
 */
final class WholeWayTest extends ApiTestCase
{
    public function testFromTheChatToTheActs(): void
    {
        $this->upload(self::taskFile('povidomlennya.json'));
        $this->extractInTheWorker();
        self::assertSame(0, $this->api('GET', '/extraction-runs')['not_processed']);

        $this->decideAboutEverything();

        self::assertSame([
            1 => '35', 2 => '105', 3 => '185', 4 => '0', 5 => '12', 6 => '8', 7 => '16', 8 => '2',
            9 => '1', 10 => '22', 11 => '7', 12 => '0', 13 => '30', 14 => '6', 15 => '140',
        ], array_column($this->api('GET', '/estimate')['lines'], 'confirmed', 'line_no'));
        self::assertSame(['Інтернет-розетки', 'Датчики руху'], array_column($this->api('GET', '/extra-works'), 'description'));
        self::assertSame([], $this->waitingForADecision());

        // 35 × 38.47 = 1346.45, 100 × 16.87 = 1687.00, 1 × 1850.00; VAT is 20 % of 4883.45.
        $first = $this->composeAct([1 => '35', 3 => '100', 9 => '1']);
        $this->assertAct($first, 1, '4883.45', '976.69', '5860.14');
        $this->api('PATCH', "/acts/$first", ['status' => 'sent'], 204);
        $this->api('PATCH', "/acts/$first", ['status' => 'agreed'], 204);
        $this->assertCable('100', '85');

        // 85 × 16.87 = 1433.95
        $second = $this->composeAct([3 => '85']);
        $this->assertAct($second, 2, '1433.95', '286.79', '1720.74');
        $this->assertCable('185', '0');
        self::assertSame('6317.40', $this->api('GET', '/estimate')['acts_total_without_vat']);

        $this->api('PATCH', "/acts/$second", ['status' => 'cancelled'], 204);
        $this->assertCable('100', '85');
        self::assertSame('4883.45', $this->api('GET', '/estimate')['acts_total_without_vat']);
        self::assertSame('agreed', $this->api('GET', "/acts/$first")['status']);

        // The same file again changes nothing.
        self::assertSame(20, $this->upload(self::taskFile('povidomlennya.json'))['skipped']);
        $this->assertCable('100', '85');
    }

    private function extractInTheWorker(): void
    {
        $id = fn (string $externalId): int => $this->message($externalId);
        $none = [['kind' => 'none', 'reason' => 'Робіт немає']];
        $this->model->willAnswer(self::answer([
            $id('m01') => $none, $id('m04') => $none, $id('m07') => $none, $id('m10') => $none, $id('m17') => $none,
            $id('m02') => [['approximate' => true] + self::work(15, 140)],
            $id('m03') => [self::work(1, 35)],
            $id('m05') => [self::work(3, 40), self::work(2, 60), self::work(5, 12)],
            $id('m06') => [self::work(8, 2)],
            $id('m08') => [['kind' => 'question', 'description' => 'Який кабель протягнули?', 'qty' => 45, 'unit' => 'м']],
            $id('m09') => [self::work(6, 6), ['kind' => 'question', 'description' => 'Чи оплачує замовник переробку?', 'qty' => 2]],
            $id('m11') => [self::correction($id('m05').':1', 35)],
            $id('m12') => [self::work(9, 1)],
            $id('m13') => [['kind' => 'duplicate', 'related' => $id('m12').':1'], ['kind' => 'extra', 'description' => 'Інтернет-розетки', 'qty' => 4, 'unit' => 'шт']],
            $id('m14') => [self::work(3, 150)],
            $id('m16') => [self::work(11, 7), ['approximate' => true] + self::work(13, 30)],
            $id('m18') => [['kind' => 'extra', 'description' => 'Датчики руху', 'qty' => 3, 'unit' => 'шт']],
            $id('m19') => [['kind' => 'question', 'description' => 'Скільки розеток на кухні?', 'line' => 6], self::work(7, 16)],
            $id('m20') => [self::work(10, 22), self::work(14, 6)],
        ]));

        $this->api('POST', '/extraction-runs', status: 202);
        self::assertNotNull(self::$kernel);
        new CommandTester(new Application(self::$kernel)->find('app:extraction-worker'))->execute(['--once' => true]);
        self::assertSame('ok', $this->api('GET', '/extraction-runs')['runs'][0]['status']);
    }

    private function decideAboutEverything(): void
    {
        $this->decide('m02', 0, 'confirm');
        $this->decide('m03', 0, 'confirm');
        $this->decide('m05', 0, 'confirm');
        $this->decide('m05', 1, 'confirm');
        $this->decide('m05', 2, 'confirm');
        $this->decide('m06', 0, 'confirm');
        $this->decide('m08', 0, 'confirm', ['line_id' => $this->lineId(2), 'separate_work' => true]);
        $this->decide('m09', 0, 'confirm');
        $this->decide('m09', 1, 'reject');
        $this->decide('m11', 0, 'confirm');
        $this->decide('m12', 0, 'confirm');
        $this->decide('m13', 0, 'agree-duplicate');
        $this->decide('m13', 1, 'accept-extra', status: 201);
        $this->decide('m14', 0, 'confirm', ['acknowledged_excess' => '25']);
        $this->decide('m16', 0, 'confirm');
        $this->decide('m16', 1, 'confirm');
        $this->decide('m18', 0, 'accept-extra', status: 201);
        $this->decide('m19', 0, 'confirm', ['qty' => '2', 'separate_work' => true]);
        $this->decide('m19', 1, 'confirm');
        $this->decide('m20', 0, 'confirm');
        $this->decide('m20', 1, 'confirm');
    }

    /**
     * @param array<string, mixed>|null $body
     */
    private function decide(string $message, int $index, string $action, ?array $body = null, int $status = 204): void
    {
        $this->api('POST', \sprintf('/proposals/%d/%s', $this->shownProposal($message, $index)['id'], $action), $body, $status);
    }

    /**
     * @return list<string>
     */
    private function waitingForADecision(): array
    {
        $waiting = [];
        foreach ($this->api('GET', '/messages') as $message) {
            foreach ($message['proposals'] as $proposal) {
                if ('pending' === $proposal['status'] && 'none' !== $proposal['kind']) {
                    $waiting[] = $message['external_id'];
                }
            }
        }

        return $waiting;
    }

    private function assertAct(int $id, int $number, string $withoutVat, string $vat, string $withVat): void
    {
        $act = $this->api('GET', "/acts/$id");
        self::assertSame([$number, $withoutVat, $vat, $withVat], [$act['number'], $act['total_without_vat'], $act['vat'], $act['total_with_vat']]);
    }

    private function assertCable(string $inActs, string $available): void
    {
        $line = $this->estimateLine(3);
        self::assertSame(['185', $inActs, $available], [$line['confirmed'], $line['in_acts'], $line['available']]);
    }
}
