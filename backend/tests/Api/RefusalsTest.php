<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Enum\ActStatus;
use App\Enum\ProposalKind;
use App\Kernel;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;

final class RefusalsTest extends ApiTestCase
{
    public function testExcessOverTheEstimate(): void
    {
        $this->confirm($this->proposal('m11', line: 3, qty: '35'));
        $next = $this->proposal('m14', line: 3, qty: '150');

        $error = $this->refused(409, 'over_estimate', 'POST', "/proposals/$next/confirm");

        self::assertSame(['line_no' => 3, 'over_by' => '25'], $error['details']);
        $this->assertConfirmed(3, '35');
        $this->assertProposalStatus('pending', $next);

        $this->api('POST', "/proposals/$next/confirm", ['acknowledged_excess' => '25'], 204);
        $this->assertConfirmed(3, '185');
    }

    public function testUnknownRecords(): void
    {
        $this->refused(404, 'not_found', 'POST', '/proposals/999999999/confirm');
        $this->refused(404, 'not_found', 'POST', '/proposals/999999999/accept-extra');
        $this->refused(404, 'not_found', 'POST', '/proposals/999999999/agree-duplicate');
        $this->refused(404, 'not_found', 'POST', '/proposals/999999999/reject');
        $this->refused(404, 'not_found', 'PATCH', '/confirmed-works/999999999', ['qty' => '1']);
        $this->refused(404, 'not_found', 'PATCH', '/estimate-lines/999999999', ['price' => '1']);
        $this->refused(404, 'not_found', 'PATCH', '/extra-works/999999999', ['note' => null]);
        $this->refused(404, 'not_found', 'POST', '/messages/999999999/no-work');
        $this->refused(404, 'not_found', 'POST', '/messages/999999999/proposals', ['description' => 'Робота', 'qty' => '1']);
        $this->refused(404, 'not_found', 'GET', '/extraction-runs/999999999');
        $this->refused(404, 'not_found', 'GET', '/acts/999999999');
        $this->refused(404, 'not_found', 'PATCH', '/acts/999999999', ['status' => 'sent']);
    }

    /**
     * Such an id must not reach the database, where it would be an unexpected error.
     */
    public function testAnIdThatCannotExist(): void
    {
        foreach (['99999999999', '99999999999999999999999', '0', '-1', 'abc'] as $id) {
            $this->refused(404, 'not_found', 'POST', "/proposals/$id/confirm");
        }
    }

    public function testUnknownPathAndMethod(): void
    {
        $this->refused(404, 'not_found', 'GET', '/nothing');
        $this->refused(405, 'method_not_allowed', 'DELETE', '/estimate');
    }

    public function testAnAgreedActIsFinal(): void
    {
        $this->confirm($this->proposal('m03', line: 1, qty: '35'));
        $this->actHolds(1, '35', ActStatus::Agreed);
        $act = (int) $this->connection->fetchOne('SELECT id FROM act');

        $error = $this->refused(409, 'status_not_allowed', 'PATCH', "/acts/$act", ['status' => 'cancelled']);

        self::assertStringContainsString('Узгоджено із замовником', $error['message']);
        self::assertSame('agreed', $this->api('GET', "/acts/$act")['status']);
    }

    #[DataProvider('provideBodiesThatAreNotObjects')]
    public function testABodyThatIsNotAnObject(string $body): void
    {
        $proposal = $this->proposal('m05', line: 3, qty: '40');

        $response = $this->send('POST', "/proposals/$proposal/confirm", $body);

        self::assertSame(422, $response->getStatusCode());
        self::assertRefusal('invalid_request', json_decode((string) $response->getContent(), true));
        $this->assertConfirmed(3, '0');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideBodiesThatAreNotObjects(): iterable
    {
        yield 'broken' => ['{"qty": "35"'];
        yield 'not JSON' => ['qty=35'];
        // PHP reads an empty list and an empty object as the same array, which would mean "confirm as it is".
        yield 'empty list' => ['[]'];
        yield 'list' => ['[{"qty": "35"}]'];
        yield 'text' => ['"35"'];
        yield 'number' => ['35'];
        yield 'null' => ['null'];
        yield 'spaces' => ['  '];
        yield 'not UTF-8' => ["{\"qty\": \"\xD0\"}"];
    }

    public function testAnotherContentType(): void
    {
        $proposal = $this->proposal('m05', line: 3, qty: '40');

        foreach (['application/x-www-form-urlencoded', 'text/plain', 'application/xml'] as $type) {
            $response = $this->send('POST', "/proposals/$proposal/confirm", '{"qty": "35"}', $type);

            self::assertSame(422, $response->getStatusCode(), $type);
            self::assertRefusal('invalid_request', json_decode((string) $response->getContent(), true));
        }
        $this->assertConfirmed(3, '0');
    }

    /**
     * @param array<string, mixed> $body
     */
    #[DataProvider('provideWrongFields')]
    public function testAWrongFieldIsNamed(string $method, string $path, array $body, string $field): void
    {
        $proposal = $this->proposal('m05', line: 3, qty: '40');
        $extra = $this->proposal('m18', ProposalKind::Extra, qty: '3', description: 'Датчики', unit: 'шт');
        $path = strtr($path, ['{proposal}' => $proposal, '{extra}' => $extra, '{message}' => $this->message('m05'), '{line}' => $this->lineId(3)]);

        $error = $this->refused(422, 'invalid_request', $method, $path, $body);

        self::assertSame([$field], $error['details']['fields']);
        self::assertStringContainsString("\"$field\"", $error['message']);
        $this->assertConfirmed(3, '0');
        self::assertSame(0, $this->connection->fetchOne('SELECT count(*) FROM extra_work'));
        self::assertSame(2, $this->connection->fetchOne('SELECT count(*) FROM proposal'));
        self::assertSame('16.87', $this->connection->fetchOne('SELECT price FROM estimate_line WHERE line_no = 3'));
    }

    /**
     * @return iterable<string, array{string, string, array<string, mixed>, string}>
     */
    public static function provideWrongFields(): iterable
    {
        $confirm = ['POST', '/proposals/{proposal}/confirm'];
        yield 'typo' => [...$confirm, ['qyt' => '35'], 'qyt'];
        yield 'name in another style' => [...$confirm, ['lineId' => 3], 'lineId'];
        yield 'number instead of a string' => [...$confirm, ['qty' => 35.5], 'qty'];
        yield 'whole number' => [...$confirm, ['qty' => 35], 'qty'];
        yield 'four decimal places' => [...$confirm, ['qty' => '35.1234'], 'qty'];
        yield 'comma' => [...$confirm, ['qty' => '35,5'], 'qty'];
        yield 'empty quantity' => [...$confirm, ['qty' => ''], 'qty'];
        yield 'exponent' => [...$confirm, ['qty' => '1e3'], 'qty'];
        yield 'text instead of a line' => [...$confirm, ['line_id' => '3'], 'line_id'];
        yield 'excess' => [...$confirm, ['acknowledged_excess' => 'так'], 'acknowledged_excess'];
        yield 'number instead of yes' => [...$confirm, ['separate_work' => 1], 'separate_work'];
        yield 'null instead of yes' => [...$confirm, ['separate_work' => null], 'separate_work'];

        yield 'rejection with a field' => ['POST', '/proposals/{proposal}/reject', ['qty' => '5'], 'qty'];
        yield 'duplicate with a field' => ['POST', '/proposals/{proposal}/agree-duplicate', ['qty' => '5'], 'qty'];
        yield 'no work with a field' => ['POST', '/messages/{message}/no-work', ['reason' => 'Фото'], 'reason'];
        yield 'extraction with a field' => ['POST', '/extraction-runs', ['limit' => 5], 'limit'];

        $accept = ['POST', '/proposals/{extra}/accept-extra'];
        yield 'long unit' => [...$accept, ['unit' => str_repeat('м', 17)], 'unit'];
        yield 'null byte in the unit' => [...$accept, ['unit' => "м\0"], 'unit'];
        yield 'null byte in the description' => [...$accept, ['description' => "а\0"], 'description'];
        yield 'null byte in the note' => [...$accept, ['note' => "а\0"], 'note'];
        yield 'long note' => [...$accept, ['note' => str_repeat('а', 2001)], 'note'];

        $add = ['POST', '/messages/{message}/proposals'];
        yield 'missing quantity' => [...$add, ['description' => 'Робота'], 'qty'];
        yield 'no quantity' => [...$add, ['description' => 'Робота', 'qty' => null], 'qty'];
        yield 'long unit by hand' => [...$add, ['description' => 'Робота', 'qty' => '1', 'unit' => str_repeat('м', 17)], 'unit'];

        yield 'missing price' => ['PATCH', '/estimate-lines/{line}', [], 'price'];
        yield 'three decimal places' => ['PATCH', '/estimate-lines/{line}', ['price' => '48.005'], 'price'];
        yield 'price as a number' => ['PATCH', '/estimate-lines/{line}', ['price' => 48], 'price'];

        $act = ['date_from' => '2026-11-30', 'date_to' => '2026-12-07', 'lines' => [['line_id' => 1, 'qty' => '1']]];
        yield 'missing lines' => ['POST', '/acts', array_diff_key($act, ['lines' => 0]), 'lines'];
        yield 'lines as a text' => ['POST', '/acts', ['lines' => 'усі'] + $act, 'lines'];
        yield 'quantity of a line' => ['POST', '/acts', ['lines' => [['line_id' => 1, 'qty' => '1'], ['line_id' => 2, 'qty' => 5]]] + $act, 'lines[1].qty'];
        yield 'decimal places in a line' => ['POST', '/acts', ['lines' => [['line_id' => 1, 'qty' => '0.0001']]] + $act, 'lines[0].qty'];
        yield 'line without an id' => ['POST', '/acts', ['lines' => [['qty' => '1']]] + $act, 'lines[0].line_id'];
        yield 'typo in a line' => ['POST', '/acts', ['lines' => [['line_id' => 1, 'qty' => '1', 'price' => '5']]] + $act, 'price'];
        yield 'date that does not exist' => ['POST', '/acts', ['date_to' => '2026-02-31'] + $act, 'date_to'];
        yield 'empty date' => ['POST', '/acts', ['date_from' => ''] + $act, 'date_from'];
        yield 'relative date' => ['POST', '/acts', ['date_from' => 'tomorrow'] + $act, 'date_from'];

        yield 'unknown status' => ['PATCH', '/acts/1', ['status' => 'paid'], 'status'];
        // Without the field the note would be deleted silently.
        yield 'missing note' => ['PATCH', '/extra-works/1', [], 'note'];
    }

    public function testALineOfAnActThatIsNotAnObject(): void
    {
        foreach ([5, '5', null, true, [], [5]] as $line) {
            $this->refused(422, 'invalid_request', 'POST', '/acts', ['date_from' => '2026-11-30', 'date_to' => '2026-12-07', 'lines' => [$line]]);
        }
    }

    public function testEveryWrongFieldIsNamed(): void
    {
        $error = $this->refused(422, 'invalid_request', 'POST', '/acts', ['date_from' => '30.11.2026', 'date_to' => '07.12.2026', 'lines' => []]);

        self::assertSame(['date_from', 'date_to'], $error['details']['fields']);
    }

    public function testQuantitiesThatTheDomainRefuses(): void
    {
        $proposal = $this->proposal('m05', line: 3, qty: '40');
        $message = $this->message('m05');

        foreach (['0', '-5', '1000000000', str_repeat('9', 400)] as $qty) {
            $this->refused(422, 'invalid_quantity', 'POST', "/proposals/$proposal/confirm", ['qty' => $qty]);
            $this->refused(422, 'invalid_quantity', 'POST', "/messages/$message/proposals", ['line_id' => $this->lineId(3), 'qty' => $qty]);
        }
        $this->assertConfirmed(3, '0');
        $this->assertProposalStatus('pending', $proposal);
    }

    /**
     * The database is really away: nothing listens on this port.
     */
    public function testAnUnexpectedErrorHasNoDetails(): void
    {
        $url = $_SERVER['DATABASE_URL'];
        $kernel = new Kernel('test', true);
        try {
            $_ENV['DATABASE_URL'] = $_SERVER['DATABASE_URL'] = 'postgresql://secret-user:secret-password@127.0.0.1:1/app?serverVersion=19';
            $response = $kernel->handle(Request::create('/api/estimate'));
        } finally {
            $_ENV['DATABASE_URL'] = $_SERVER['DATABASE_URL'] = $url;
            $kernel->shutdown();
        }

        self::assertSame(500, $response->getStatusCode());
        $error = self::assertRefusal('internal_error', json_decode((string) $response->getContent(), true));
        self::assertSame([], $error['details']);
        self::assertDoesNotMatchRegularExpression('/SQL|secret|127\.0|onnect/', (string) $response->getContent());
    }
}
