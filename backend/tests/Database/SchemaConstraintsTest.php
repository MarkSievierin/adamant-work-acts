<?php

declare(strict_types=1);

namespace App\Tests\Database;

use App\Enum\ActStatus;
use App\Enum\ExtractionRunStatus;
use App\Enum\MessageExtractionStatus;
use App\Enum\ProposalKind;
use App\Enum\ProposalStatus;
use App\Tests\DatabaseTestCase;
use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Checks the last line of defence: what the database refuses even when the code has a bug.
 */
final class SchemaConstraintsTest extends DatabaseTestCase
{
    private const string NOW = '2026-12-07T18:00:00+02:00';

    private int $estimateId;
    private int $lineId;
    private int $messageId;
    private int $proposalId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->estimateId = $this->insert('estimate', ['object_name' => 'Test object', 'currency' => 'UAH', 'vat_rate' => '0.20']);
        $this->lineId = $this->insert('estimate_line', $this->row('estimate_line'));
        $this->insert('chat_import', ['estimate_id' => $this->estimateId, 'filename' => 'chat.json', 'created_at' => self::NOW]);
        $this->messageId = $this->insert('chat_message', $this->row('chat_message'));
        $this->proposalId = $this->insert('proposal', $this->row('proposal'));
    }

    /**
     * @param array<string, scalar|null> $changes
     */
    #[DataProvider('provideForbiddenRows')]
    public function testDatabaseRejects(string $constraint, string $table, array $changes): void
    {
        if ('act_line' === $table) {
            $this->insert('act', $this->row('act'));
        }

        $this->expectException(DriverException::class);
        $this->expectExceptionMessageMatches('/"'.$constraint.'"/');

        $this->insert($table, [...$this->row($table), ...$changes]);
    }

    /**
     * @return iterable<string, array{string, string, array<string, scalar|null>}>
     */
    public static function provideForbiddenRows(): iterable
    {
        yield 'estimate line number twice' => ['uniq_estimate_line_no', 'estimate_line', []];
        yield 'estimate line without quantity' => ['chk_estimate_line_qty', 'estimate_line', ['line_no' => 2, 'qty' => '0']];
        yield 'estimate line with a negative price' => ['chk_estimate_line_price', 'estimate_line', ['line_no' => 2, 'price' => '-0.01']];
        yield 'same chat message twice' => ['uniq_chat_message_external', 'chat_message', []];

        yield 'work without an estimate line' => ['chk_proposal_work', 'proposal', ['estimate_line_id' => null]];
        yield 'work without a quantity' => ['chk_proposal_work', 'proposal', ['qty' => null]];
        yield 'extra work bound to an estimate line' => ['chk_proposal_extra', 'proposal', ['kind' => 'extra', 'description' => '4 інтернет-розетки']];
        yield 'extra work without a description' => ['chk_proposal_extra', 'proposal', ['kind' => 'extra', 'estimate_line_id' => null]];
        yield 'question without a text' => ['chk_proposal_question', 'proposal', ['kind' => 'question']];
        yield 'duplicate of nothing' => ['chk_proposal_duplicate', 'proposal', ['kind' => 'duplicate']];
        yield 'correction of nothing' => ['chk_proposal_correction', 'proposal', ['kind' => 'correction']];
        yield 'no work without a reason' => ['chk_proposal_none', 'proposal', ['kind' => 'none']];
        yield 'proposal with zero quantity' => ['chk_proposal_qty', 'proposal', ['qty' => '0']];
        yield 'decided proposal without the time' => ['chk_proposal_decided_at', 'proposal', ['status' => 'confirmed']];

        yield 'confirmed work with zero quantity' => ['chk_confirmed_work_qty', 'confirmed_work', ['qty' => '0']];
        yield 'acknowledged excess of zero' => ['chk_confirmed_work_over_estimate_qty', 'confirmed_work', ['over_estimate_qty' => '0']];

        yield 'act period backwards' => ['chk_act_period', 'act', ['date_from' => '2026-12-08']];
        yield 'agreed act that was never sent' => ['chk_act_status_times', 'act', ['status' => 'agreed', 'agreed_at' => self::NOW]];
        yield 'agreed act with a cancellation time' => ['chk_act_status_times', 'act', ['status' => 'agreed', 'sent_at' => self::NOW, 'agreed_at' => self::NOW, 'cancelled_at' => self::NOW]];
        yield 'cancelled act without the time' => ['chk_act_status_times', 'act', ['status' => 'cancelled']];
        yield 'act VAT summed by lines' => ['chk_act_vat', 'act', ['vat' => '11.06', 'total_with_vat' => '66.40']];
        yield 'act total that does not add up' => ['chk_act_total', 'act', ['total_with_vat' => '66.40']];

        yield 'act line with zero quantity' => ['chk_act_line_qty', 'act_line', ['qty' => '0', 'amount' => '0']];
        yield 'act line amount rounded down' => ['chk_act_line_amount', 'act_line', ['amount' => '598.88']];
    }

    public function testProposalHasOneActiveConfirmation(): void
    {
        $this->insert('confirmed_work', $this->row('confirmed_work'));

        $this->expectException(DriverException::class);
        $this->expectExceptionMessageMatches('/"uniq_confirmed_work_active_proposal"/');

        $this->insert('confirmed_work', $this->row('confirmed_work'));
    }

    public function testProposalCanBeConfirmedAgainAfterRevocation(): void
    {
        $this->insert('confirmed_work', [...$this->row('confirmed_work'), 'revoked_at' => self::NOW]);
        $this->insert('confirmed_work', $this->row('confirmed_work'));

        self::assertSame(1, $this->connection->fetchOne('SELECT count(*) FROM confirmed_work WHERE revoked_at IS NULL'));
    }

    public function testNumberOfCancelledActCannotBeReused(): void
    {
        $this->insert('act', [...$this->row('act'), 'status' => 'cancelled', 'cancelled_at' => self::NOW]);

        $this->expectException(DriverException::class);
        $this->expectExceptionMessageMatches('/"uniq_act_number"/');

        $this->insert('act', $this->row('act'));
    }

    public function testEstimateLineAppearsOnceInAnAct(): void
    {
        $this->insert('act', $this->row('act'));
        $this->insert('act_line', $this->row('act_line'));

        $this->expectException(DriverException::class);
        $this->expectExceptionMessageMatches('/"uniq_act_line_estimate_line"/');

        $this->insert('act_line', [...$this->row('act_line'), 'line_no' => 2]);
    }

    /**
     * @param class-string<\BackedEnum> $enum
     */
    #[DataProvider('provideEnums')]
    public function testCheckListsTheSameValuesAsTheEnum(string $constraint, string $enum): void
    {
        $definition = $this->connection->fetchOne('SELECT pg_get_constraintdef(oid) FROM pg_constraint WHERE conname = ?', [$constraint]);
        self::assertIsString($definition);
        preg_match_all("/'([a-z]+)'/", $definition, $matches);

        self::assertEqualsCanonicalizing(array_column($enum::cases(), 'value'), $matches[1]);
    }

    /**
     * @return iterable<string, array{string, class-string<\BackedEnum>}>
     */
    public static function provideEnums(): iterable
    {
        yield 'act status' => ['chk_act_status', ActStatus::class];
        yield 'run status' => ['chk_extraction_run_status', ExtractionRunStatus::class];
        yield 'message status' => ['chk_chat_message_extraction_status', MessageExtractionStatus::class];
        yield 'proposal kind' => ['chk_proposal_kind', ProposalKind::class];
        yield 'proposal status' => ['chk_proposal_status', ProposalStatus::class];
    }

    /**
     * A valid row of the table. Tests change one thing in it.
     *
     * @return array<string, scalar|null>
     */
    private function row(string $table): array
    {
        return match ($table) {
            'estimate_line' => ['estimate_id' => $this->estimateId, 'line_no' => 1, 'name' => 'Cable', 'unit' => 'м', 'qty' => '160', 'price' => '16.87'],
            'chat_message' => [
                'estimate_id' => $this->estimateId,
                'chat_import_id' => $this->connection->fetchOne('SELECT max(id) FROM chat_import'),
                'chat' => 'Test chat', 'external_id' => 'm01', 'author' => 'petro', 'sent_at' => self::NOW,
                'attachments' => '[]', 'extraction_status' => 'pending',
            ],
            'proposal' => [
                'chat_message_id' => $this->messageId, 'kind' => 'work', 'estimate_line_id' => $this->lineId, 'qty' => '40',
                'approximate' => 'false', 'status' => 'pending', 'created_at' => self::NOW,
            ],
            'confirmed_work' => ['proposal_id' => $this->proposalId, 'estimate_line_id' => $this->lineId, 'qty' => '40', 'confirmed_at' => self::NOW],
            'act' => [
                'estimate_id' => $this->estimateId, 'number' => 1, 'date_from' => '2026-11-30', 'date_to' => '2026-12-07',
                'status' => 'draft', 'vat_rate' => '0.20', 'created_at' => self::NOW,
                'total_without_vat' => '55.34', 'vat' => '11.07', 'total_with_vat' => '66.41',
            ],
            'act_line' => [
                'act_id' => $this->connection->fetchOne('SELECT max(id) FROM act'), 'estimate_line_id' => $this->lineId, 'line_no' => 1,
                'name' => 'Cable', 'unit' => 'м', 'qty' => '35.5', 'price' => '16.87', 'amount' => '598.89',
            ],
            default => throw new \LogicException('No sample row for '.$table),
        };
    }

    /**
     * @param array<string, scalar|null> $row
     */
    private function insert(string $table, array $row): int
    {
        $this->connection->insert($table, $row);

        return (int) $this->connection->lastInsertId();
    }
}
