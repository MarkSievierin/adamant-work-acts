<?php

declare(strict_types=1);

namespace App\Tests\Application\Extraction;

use App\Application\Chat\ImportChat;
use App\Enum\ExtractionRunStatus;

/**
 * The chat of the task goes from the file to proposals. The answer of the model is written by hand:
 * it is what a good model should say, so the test checks our part and not the model.
 */
final class TwentyMessagesExtractionTest extends ExtractionTestCase
{
    public function testProposalsOfTheWholeChat(): void
    {
        $this->service(ImportChat::class)($this->estimateId(), 'povidomlennya.json', (string) file_get_contents(__DIR__.'/../../../data/povidomlennya.json'));
        $id = fn (string $externalId): int => $this->message($externalId);
        $none = static fn (string $reason): array => [['kind' => 'none', 'reason' => $reason]];

        $this->model->willAnswer(self::answer([
            $id('m01') => $none('Лише початок робіт'),
            $id('m02') => [['approximate' => true] + self::work(15, 140)],
            $id('m03') => [self::work(1, 35)],
            $id('m04') => $none('Запитання інженера'),
            $id('m05') => [self::work(3, 40), self::work(2, 60), self::work(5, 12)],
            $id('m06') => [self::work(8, 2)],
            $id('m07') => $none('Привезли матеріали'),
            $id('m08') => [['kind' => 'question', 'description' => 'Який кабель протягнули?', 'qty' => 45, 'unit' => 'м']],
            $id('m09') => [self::work(6, 6), ['kind' => 'question', 'description' => 'Чи оплачує замовник переробку двох розеток?', 'qty' => 2]],
            $id('m10') => $none('Прохання замовника, а не виконана робота'),
            $id('m11') => [self::correction($id('m05').':1', 35)],
            $id('m12') => [self::work(9, 1)],
            $id('m13') => [['kind' => 'duplicate', 'related' => $id('m12').':1'], ['kind' => 'extra', 'description' => 'Інтернет-розетки', 'qty' => 4, 'unit' => 'шт']],
            $id('m14') => [self::work(3, 150)],
            $id('m16') => [self::work(11, 7), ['approximate' => true] + self::work(13, 30)],
            $id('m17') => $none('Фото'),
            $id('m18') => [['kind' => 'extra', 'description' => 'Датчики руху', 'qty' => 3, 'unit' => 'шт']],
            $id('m19') => [['kind' => 'question', 'description' => 'Скільки розеток на кухні?', 'line' => 6], self::work(7, 16)],
            $id('m20') => [self::work(10, 22), self::work(14, 6)],
        ]));

        $result = $this->extract();

        self::assertSame([ExtractionRunStatus::Ok, 19, []], [$result->status, $result->saved, $result->failures]);
        // m15 is a forward: the import has closed it without the model.
        self::assertNotContains($id('m15'), array_column($this->model->requests[0]->messages, 'message'));
        self::assertSame([
            'm01 none', 'm02 work 15 140 ~', 'm03 work 1 35', 'm04 none', 'm05 work 3 40', 'm05 work 2 60', 'm05 work 5 12', 'm06 work 8 2',
            'm07 none', 'm08 question 45', 'm09 work 6 6', 'm09 question 2', 'm10 none', 'm11 correction 35 -> m05 3', 'm12 work 9 1',
            'm13 duplicate -> m12 9', 'm13 extra 4', 'm14 work 3 150', 'm16 work 11 7', 'm16 work 13 30 ~', 'm17 none', 'm18 extra 3',
            'm19 question 6', 'm19 work 7 16', 'm20 work 10 22', 'm20 work 14 6',
        ], $this->connection->fetchFirstColumn(<<<'SQL'
            SELECT concat_ws(' ', message.external_id, proposal.kind, line.line_no, trim_scale(proposal.qty),
                CASE WHEN proposal.approximate THEN '~' END, '-> ' || original_message.external_id || ' ' || original_line.line_no)
            FROM proposal
            JOIN chat_message message ON message.id = proposal.chat_message_id
            LEFT JOIN estimate_line line ON line.id = proposal.estimate_line_id
            LEFT JOIN proposal original ON original.id = proposal.related_proposal_id
            LEFT JOIN chat_message original_message ON original_message.id = original.chat_message_id
            LEFT JOIN estimate_line original_line ON original_line.id = original.estimate_line_id
            ORDER BY proposal.id
            SQL));
        self::assertSame(0, $this->connection->fetchOne('SELECT count(*) FROM confirmed_work'));
        self::assertSame(['import' => 1, 'model' => 19], $this->connection->fetchAllKeyValue('SELECT processed_by, count(*) FROM chat_message GROUP BY 1 ORDER BY 1'));
    }
}
