<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Enum\ProposalKind;

final class DecisionsTest extends ApiTestCase
{
    public function testConfirmedWithChanges(): void
    {
        $m08 = $this->proposal('m08', ProposalKind::Question, qty: '45');
        $this->refused(422, 'incomplete', 'POST', "/proposals/$m08/confirm", []);

        $this->api('POST', "/proposals/$m08/confirm", ['line_id' => $this->lineId(2), 'qty' => '44.5'], 204);

        $this->assertConfirmed(2, '44.5');
    }

    public function testConfirmedTwice(): void
    {
        $m03 = $this->proposal('m03', line: 1, qty: '35');
        $this->api('POST', "/proposals/$m03/confirm", status: 204);

        $this->refused(409, 'already_decided', 'POST', "/proposals/$m03/confirm");

        $this->assertConfirmed(1, '35');
    }

    public function testLineThatIsNotInTheEstimate(): void
    {
        $m03 = $this->proposal('m03', line: 1, qty: '35');

        $this->refused(404, 'not_found', 'POST', "/proposals/$m03/confirm", ['line_id' => 99_999_999_999]);
    }

    /**
     * Each quantity fits into the database, but the excess of their sum does not.
     */
    public function testASumThatCannotBeStored(): void
    {
        $this->confirm($this->proposal('m03', line: 9, qty: '999999999'), acknowledgedExcess: '999999998');
        $next = $this->proposal('m04', line: 9, qty: '999999999');

        $this->refused(422, 'invalid_quantity', 'POST', "/proposals/$next/confirm", ['acknowledged_excess' => '1999999997']);

        $this->assertConfirmed(9, '999999999');
    }

    public function testConfirmedVolumeIsChanged(): void
    {
        $m05 = $this->proposal('m05', line: 2, qty: '45');
        $this->api('POST', "/proposals/$m05/confirm", status: 204);
        $work = $this->shownProposal('m05')['volume']['confirmed_work_id'];
        $change = ['line_id' => $this->lineId(3), 'qty' => '161'];
        self::assertSame('1', $this->refused(409, 'over_estimate', 'PATCH', "/confirmed-works/$work", $change)['details']['over_by']);

        $this->api('PATCH', "/confirmed-works/$work", $change + ['acknowledged_excess' => '1'], 204);

        $volume = $this->shownProposal('m05')['volume'];
        self::assertSame([$this->lineId(3), '161', '1'], [$volume['line_id'], $volume['qty'], $volume['over_estimate_qty']]);
        $this->refused(409, 'already_revoked', 'PATCH', "/confirmed-works/$work", ['qty' => '5']);
    }

    public function testAChangeThatChangesNothing(): void
    {
        $this->confirm($this->proposal('m05', line: 2, qty: '45'));
        $volume = $this->shownProposal('m05')['volume'];

        foreach ([[], ['line_id' => $this->lineId(2), 'qty' => '45.0']] as $body) {
            $this->api('PATCH', '/confirmed-works/'.$volume['confirmed_work_id'], $body, 204);
        }

        self::assertSame($volume, $this->shownProposal('m05')['volume']);
        self::assertSame(1, $this->connection->fetchOne('SELECT count(*) FROM confirmed_work'), 'The history has no change.');
    }

    public function testVolumeInAnActIsNotReduced(): void
    {
        $this->confirm($this->proposal('m01', line: 1, qty: '120'));
        $this->actHolds(1, '100');
        $work = $this->shownProposal('m01')['volume']['confirmed_work_id'];

        $error = $this->refused(409, 'below_acts', 'PATCH', "/confirmed-works/$work", ['qty' => '90']);

        self::assertSame('100', $error['details']['in_acts']);
        $this->assertConfirmed(1, '120');
    }

    public function testSeparateWork(): void
    {
        $this->upload(self::taskFile('povidomlennya.json'));
        $work = ['line_id' => $this->lineId(3), 'qty' => '40'];
        $m05 = $this->api('POST', '/messages/'.$this->message('m05').'/proposals', $work, 201)['id'];
        $m15 = $this->api('POST', '/messages/'.$this->message('m15').'/proposals', $work, 201)['id'];
        $this->api('POST', "/proposals/$m05/confirm", status: 204);

        $error = $this->refused(409, 'forward_counted', 'POST', "/proposals/$m15/confirm");
        self::assertSame(['line_no' => 3, 'message' => 'm05', 'qty' => '40'], $error['details']);

        $this->api('POST', "/proposals/$m15/confirm", ['separate_work' => true], 204);
        $this->assertConfirmed(3, '80');
    }

    public function testAQuestionOnACountedLine(): void
    {
        $this->api('POST', '/proposals/'.$this->proposal('m05', line: 3, qty: '40').'/confirm', status: 204);
        $m11 = $this->proposal('m11', ProposalKind::Question, line: 3, qty: '35');

        $error = $this->refused(409, 'line_counted', 'POST', "/proposals/$m11/confirm");
        self::assertSame(['line_no' => 3, 'message' => 'm05', 'qty' => '40'], $error['details']);
        $this->assertConfirmed(3, '40');

        $this->api('POST', "/proposals/$m11/confirm", ['separate_work' => true], 204);
        $this->assertConfirmed(3, '75');
    }

    public function testVolumeIsMovedAsSeparateWork(): void
    {
        $this->upload(self::taskFile('povidomlennya.json'));
        foreach (['m05' => 3, 'm15' => 2] as $message => $line) {
            $id = $this->api('POST', '/messages/'.$this->message($message).'/proposals', ['line_id' => $this->lineId($line), 'qty' => '40'], 201)['id'];
            $this->api('POST', "/proposals/$id/confirm", status: 204);
        }
        $path = '/confirmed-works/'.$this->shownProposal('m15')['volume']['confirmed_work_id'];
        $this->refused(409, 'forward_counted', 'PATCH', $path, ['line_id' => $this->lineId(3)]);

        $this->api('PATCH', $path, ['line_id' => $this->lineId(3), 'separate_work' => true], 204);

        $this->assertConfirmed(3, '80');
        $this->assertConfirmed(2, '0');
    }

    public function testDuplicate(): void
    {
        $m12 = $this->proposal('m12', line: 9, qty: '1');
        $m13 = $this->proposal('m13', ProposalKind::Duplicate, related: $m12);
        $this->refused(409, 'original_pending', 'POST', "/proposals/$m13/agree-duplicate");
        $this->api('POST', "/proposals/$m12/confirm", status: 204);

        $this->api('POST', "/proposals/$m13/agree-duplicate", status: 204);

        $this->assertConfirmed(9, '1');
        $shown = $this->shownProposal('m13');
        self::assertSame(['confirmed', null, null], [$shown['status'], $shown['volume'], $shown['extra_work_id']]);
        $this->refused(409, 'not_duplicate', 'POST', "/proposals/$m12/agree-duplicate");
    }

    public function testRejection(): void
    {
        $m05 = $this->proposal('m05', line: 5, qty: '12');
        $this->api('POST', "/proposals/$m05/confirm", status: 204);

        $this->api('POST', "/proposals/$m05/reject", status: 204);

        $this->assertConfirmed(5, '0');
        self::assertSame('rejected', $this->shownProposal('m05')['status']);
    }

    public function testExtraWork(): void
    {
        $m18 = $this->proposal('m18', ProposalKind::Extra, qty: '3', description: 'Датчики руху', unit: 'шт');

        $id = $this->api('POST', "/proposals/$m18/accept-extra", ['description' => 'Датчики руху в коридорі', 'unit' => 'компл', 'qty' => '2', 'note' => 'Ціну узгоджено'], 201)['id'];

        $works = $this->api('GET', '/extra-works');
        self::assertCount(1, $works);
        self::assertIsString($works[0]['created_at']);
        unset($works[0]['created_at']);
        self::assertSame([
            'id' => $id, 'proposal_id' => $m18, 'message_id' => $this->message('m18'), 'external_id' => 'm18',
            'description' => 'Датчики руху в коридорі', 'unit' => 'компл', 'qty' => '2', 'note' => 'Ціну узгоджено',
        ], $works[0]);

        $this->api('PATCH', "/extra-works/$id", ['note' => null], 204);
        self::assertNull($this->api('GET', '/extra-works')[0]['note']);
    }

    public function testExtraWorkThatIsNotComplete(): void
    {
        $m18 = $this->proposal('m18', ProposalKind::Extra, qty: '3', description: 'Датчики руху');

        $this->refused(422, 'incomplete', 'POST', "/proposals/$m18/accept-extra");
        $this->refused(422, 'incomplete', 'POST', "/proposals/$m18/accept-extra", ['unit' => ' ']);
        $this->refused(422, 'invalid_quantity', 'POST', "/proposals/$m18/accept-extra", ['unit' => 'шт', 'qty' => '1000000000']);

        $this->assertProposalStatus('pending', $m18);
    }

    public function testWorkAddedByHand(): void
    {
        $m03 = $this->pending('m03');

        $id = $this->api('POST', "/messages/$m03/proposals", ['line_id' => $this->lineId(1), 'qty' => '35', 'unit' => 'м'], 201)['id'];

        self::assertSame([$id], $this->proposalIds($m03));
        $work = $this->shownProposal('m03');
        self::assertSame(['work', $this->lineId(1), '35', 'м'], [$work['kind'], $work['line_id'], $work['qty'], $work['unit']]);
        $this->assertMessage($m03, 'done', 'engineer', 1);
        $this->refused(422, 'incomplete', 'POST', "/messages/$m03/proposals", ['qty' => '35']);
    }

    public function testExtraWorkAddedByHand(): void
    {
        $m18 = $this->pending('m18');

        foreach (['шт' => 'шт', ' ' => null] as $unit => $stored) {
            $this->api('POST', "/messages/$m18/proposals", ['description' => 'Датчики руху', 'qty' => '3', 'unit' => $unit], 201);
            $proposals = $this->shownMessage('m18')['proposals'];
            $work = end($proposals);
            self::assertSame(['extra', null, 'Датчики руху', '3', $stored], [$work['kind'], $work['line_id'], $work['description'], $work['qty'], $work['unit']]);
        }
    }
}
