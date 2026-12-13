<?php

declare(strict_types=1);

namespace App\Tests\Application\Volume;

use App\Application\EstimateTransaction;
use App\Application\Volume\AddProposal;
use App\Entity\Estimate;
use App\Enum\ActStatus;
use App\Repository\ProposalRepository;
use App\Repository\VolumeRepository;
use App\Rule\RuleCode;
use App\Volume\VolumeLedger;
use BcMath\Number;
use Doctrine\ORM\EntityManagerInterface;

final class VolumeAccountingTest extends VolumeTestCase
{
    public function testAvailableIsConfirmedWithoutActsThatAreNotCancelled(): void
    {
        $this->confirm($this->proposal('m02', line: 15, qty: '70'));
        $this->confirm($this->proposal('m03', line: 15, qty: '50'));
        $this->actHolds(15, '50', ActStatus::Agreed);
        $this->actHolds(15, '10', ActStatus::Sent);
        $this->actHolds(15, '25.5');
        $this->actHolds(15, '15', ActStatus::Cancelled);

        $volume = $this->service(VolumeRepository::class)->ofEstimate($this->estimateId())[$this->lineId(15)];

        self::assertSame(0, $volume->planned->compare('150'));
        self::assertSame(0, $volume->confirmed->compare('120'));
        self::assertSame(0, $volume->inActs->compare('85.5'));
        self::assertSame(0, $volume->available->compare('34.5'));
    }

    public function testLineWithoutWorkHasZeroVolume(): void
    {
        $volumes = $this->service(VolumeRepository::class)->ofEstimate($this->estimateId());

        self::assertCount(15, $volumes);
        self::assertSame(0, $volumes[$this->lineId(12)]->available->compare('0'));
    }

    public function testOperationSeesDataChangedAfterItWasLoaded(): void
    {
        $estimate = $this->service(EntityManagerInterface::class)->find(Estimate::class, $this->estimateId());
        self::assertNotNull($estimate);
        self::assertSame(0, $estimate->line($this->lineId(6))->price->compare('45.19'));
        $this->connection->executeStatement('UPDATE estimate_line SET price = 48.00 WHERE line_no = 6');

        $price = $this->service(EstimateTransaction::class)->run(
            $this->estimateId(),
            fn (Estimate $locked) => $locked->line($this->lineId(6))->price,
        );

        self::assertSame(0, $price->compare('48.00'));
    }

    public function testRefusedOperationIsNotSavedByTheNextOne(): void
    {
        $this->confirm($this->proposal('m05', line: 3, qty: '35'));
        $tooMuch = $this->proposal('m14', line: 3, qty: '150');
        $this->assertRefused(RuleCode::OverEstimate, fn () => $this->confirm($tooMuch));

        $this->service(AddProposal::class)($this->message('m06'), $this->lineId(8), self::number('2'));

        $this->assertProposalStatus('pending', $tooMuch);
    }

    public function testSecondWriteInOneOperationSeesTheFirstOne(): void
    {
        $first = $this->proposal('m05', line: 3, qty: '100');
        $second = $this->proposal('m14', line: 3, qty: '100');

        $this->assertRefused(RuleCode::OverEstimate, fn () => $this->service(EstimateTransaction::class)->run(
            $this->estimateId(),
            function (Estimate $estimate) use ($first, $second): void {
                $proposals = $this->service(ProposalRepository::class);
                $volumeLedger = $this->service(VolumeLedger::class);
                $volumeLedger->set($proposals->get($first), $estimate->line($this->lineId(3)), new Number(100), null);
                $volumeLedger->set($proposals->get($second), $estimate->line($this->lineId(3)), new Number(100), null);
            },
        ));
    }

    public function testOperationsCannotBeNested(): void
    {
        $transaction = $this->service(EstimateTransaction::class);

        $this->expectException(\LogicException::class);

        $transaction->run($this->estimateId(), fn () => $transaction->run($this->estimateId(), static fn () => null));
    }

    public function testFailedOperationLeavesNothingBehind(): void
    {
        $this->confirm($this->proposal('m05', line: 3, qty: '35'));

        $error = new \RuntimeException('Something broke');
        try {
            $this->service(EstimateTransaction::class)->run($this->estimateId(), function () use ($error): void {
                $this->connection->executeStatement('DELETE FROM confirmed_work');
                throw $error;
            });
        } catch (\RuntimeException $caught) {
            self::assertSame($error, $caught);
        }

        $this->assertConfirmed(3, '35');
    }
}
