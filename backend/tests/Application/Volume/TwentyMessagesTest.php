<?php

declare(strict_types=1);

namespace App\Tests\Application\Volume;

use App\Application\Volume\AcceptExtraWork;
use App\Application\Volume\AgreeWithDuplicate;
use App\Application\Volume\RejectProposal;
use App\Enum\ProposalKind;

/**
 * The whole chat of the task with the decisions of the engineer.
 * The expected volume is calculated by hand from the messages.
 */
final class TwentyMessagesTest extends VolumeTestCase
{
    public function testConfirmedVolumeOfTheWholeChat(): void
    {
        $this->confirm($this->proposal('m02', line: 15, qty: '140'));
        $this->confirm($this->proposal('m03', line: 1, qty: '35'));
        $cable = $this->proposal('m05', line: 3, qty: '40');
        $this->confirm($cable);
        $this->confirm($this->proposal('m05', line: 2, qty: '60'));
        $this->confirm($this->proposal('m05', line: 5, qty: '12'));
        $this->confirm($this->proposal('m06', line: 8, qty: '2'));
        // The engineer finds out that it was the cable 3×1,5.
        $this->confirm($this->proposal('m08', ProposalKind::Question, qty: '45'), line: 2, separateWork: true);
        $this->confirm($this->proposal('m09', line: 6, qty: '6'));
        // Rework of two sockets is not paid by this estimate.
        $this->service(RejectProposal::class)($this->proposal('m09', ProposalKind::Question, qty: '2', description: 'Переробка двох розеток'));
        $this->confirm($this->proposal('m11', ProposalKind::Correction, qty: '35', related: $cable));
        $panel = $this->proposal('m12', line: 9, qty: '1');
        $this->confirm($panel);
        $this->service(AgreeWithDuplicate::class)($this->proposal('m13', ProposalKind::Duplicate, line: 9, qty: '1', related: $panel));
        $this->service(AcceptExtraWork::class)($this->proposal('m13', ProposalKind::Extra, qty: '4', description: 'Інтернет-розетки', unit: 'шт'));
        $this->confirm($this->proposal('m14', line: 3, qty: '150'), acknowledgedExcess: '25');
        // m15 is a forward of m05: the import marks it, and it gets no proposals.
        $this->confirm($this->proposal('m16', line: 11, qty: '7'));
        $this->confirm($this->proposal('m16', line: 13, qty: '30'));
        $this->service(AcceptExtraWork::class)($this->proposal('m18', ProposalKind::Extra, qty: '3', description: 'Датчики руху', unit: 'шт'));
        // "A couple of sockets": the engineer asks and gets 2.
        $this->confirm($this->proposal('m19', ProposalKind::Question, line: 6, description: 'Скільки розеток?'), qty: '2', separateWork: true);
        $this->confirm($this->proposal('m19', line: 7, qty: '16'));
        $this->confirm($this->proposal('m20', line: 10, qty: '22'));
        $this->confirm($this->proposal('m20', line: 14, qty: '6'));

        $expected = [
            1 => '35', 2 => '105', 3 => '185', 4 => '0', 5 => '12', 6 => '8', 7 => '16', 8 => '2',
            9 => '1', 10 => '22', 11 => '7', 12 => '0', 13 => '30', 14 => '6', 15 => '140',
        ];
        foreach ($expected as $line => $qty) {
            $this->assertConfirmed($line, $qty);
        }
        self::assertSame(2, $this->connection->fetchOne('SELECT count(*) FROM extra_work'));
        self::assertSame(0, $this->connection->fetchOne("SELECT count(*) FROM proposal WHERE status = 'pending'"));
    }
}
