<?php

declare(strict_types=1);

namespace App\Tests\Database;

use App\Enum\ActStatus;
use App\Enum\ExtractionRunStatus;
use App\Enum\MessageExtractionStatus;
use App\Enum\MessageOutcome;
use App\Enum\MessageProcessor;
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

    /** Data providers are static, so the real id is put in later. */
    private const string EXISTING_PROPOSAL = '@existing-proposal';

    private int $estimateId;
    private int $lineId;
    private int $messageId;
    private int $proposalId;
    private int $runId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->estimateId = $this->insert('estimate', $this->row('estimate'));
        $this->lineId = $this->insert('estimate_line', $this->row('estimate_line'));
        $this->insert('chat_import', ['estimate_id' => $this->estimateId, 'filename' => 'chat.json', 'created_at' => self::NOW]);
        $this->messageId = $this->insert('chat_message', $this->row('chat_message'));
        $this->proposalId = $this->insert('proposal', $this->row('proposal'));
        $this->runId = $this->insert('extraction_run', $this->row('extraction_run'));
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

        $this->insertChanged($table, $changes);
    }

    /**
     * A constraint that is too strict blocks the engineer, so the allowed states are checked too.
     *
     * @param array<string, scalar|null> $changes
     */
    #[DataProvider('provideAllowedRows')]
    public function testDatabaseAccepts(string $table, array $changes): void
    {
        $this->expectNotToPerformAssertions();

        $this->insertChanged($table, $changes);
    }

    /**
     * @return iterable<string, array{string, array<string, scalar|null>}>
     */
    public static function provideAllowedRows(): iterable
    {
        yield 'draft act' => ['act', []];
        yield 'sent act' => ['act', ['status' => 'sent', 'sent_at' => self::NOW]];
        yield 'agreed act' => ['act', ['status' => 'agreed', 'sent_at' => self::NOW, 'agreed_at' => self::NOW]];
        yield 'cancelled draft' => ['act', ['status' => 'cancelled', 'cancelled_at' => self::NOW]];
        yield 'cancelled after sending' => ['act', ['status' => 'cancelled', 'sent_at' => self::NOW, 'cancelled_at' => self::NOW]];
        yield 'act for one day' => ['act', ['date_from' => '2026-12-07']];

        yield 'failed message' => ['chat_message', ['external_id' => 'm02', 'extraction_status' => 'failed']];
        yield 'processed message' => ['chat_message', ['external_id' => 'm02', 'extraction_status' => 'done', 'processed_by' => 'engineer']];

        yield 'queued run' => ['extraction_run', ['status' => 'queued', 'model' => null, 'started_at' => null, 'finished_at' => null]];
        yield 'running run' => ['extraction_run', ['status' => 'running', 'finished_at' => null]];
        yield 'partly saved run' => ['extraction_run', ['status' => 'partial']];
        yield 'message of a run' => ['extraction_run_message', []];
        yield 'failed message of a run' => ['extraction_run_message', ['outcome' => 'failed', 'error' => 'Немає результату']];

        yield 'extra work without a quantity' => ['proposal', ['kind' => 'extra', 'estimate_line_id' => null, 'qty' => null, 'description' => 'Датчики руху']];
        yield 'question with a quantity only' => ['proposal', ['kind' => 'question', 'estimate_line_id' => null, 'qty' => '45', 'description' => 'Який кабель?']];
        yield 'question with an estimate line only' => ['proposal', ['kind' => 'question', 'qty' => null, 'description' => 'Скільки розеток?']];
        yield 'duplicate' => ['proposal', ['kind' => 'duplicate', 'related_proposal_id' => self::EXISTING_PROPOSAL]];
        yield 'correction' => ['proposal', ['kind' => 'correction', 'related_proposal_id' => self::EXISTING_PROPOSAL]];
        yield 'no work' => ['proposal', ['kind' => 'none', 'estimate_line_id' => null, 'qty' => null, 'reason' => 'Привезли матеріали']];
        yield 'confirmed proposal' => ['proposal', ['status' => 'confirmed', 'decided_at' => self::NOW]];
        yield 'acknowledged excess' => ['confirmed_work', ['over_estimate_qty' => '25']];
        yield 'extra work' => ['extra_work', []];
    }

    /**
     * @return iterable<string, array{string, string, array<string, scalar|null>}>
     */
    public static function provideForbiddenRows(): iterable
    {
        yield 'same object twice' => ['uniq_estimate_object_name', 'estimate', []];
        yield 'estimate with a negative VAT rate' => ['chk_estimate_vat_rate', 'estimate', ['object_name' => 'Other', 'vat_rate' => '-0.20']];
        yield 'estimate line number twice' => ['uniq_estimate_line_no', 'estimate_line', []];
        yield 'estimate line without quantity' => ['chk_estimate_line_qty', 'estimate_line', ['line_no' => 2, 'qty' => '0']];
        yield 'estimate line with a negative price' => ['chk_estimate_line_price', 'estimate_line', ['line_no' => 2, 'price' => '-0.01']];
        yield 'same chat message twice' => ['uniq_chat_message_external', 'chat_message', []];

        yield 'processed message without a source' => ['chk_chat_message_processed_by_done', 'chat_message', ['external_id' => 'm02', 'extraction_status' => 'done']];
        yield 'pending message with a source' => ['chk_chat_message_processed_by_done', 'chat_message', ['external_id' => 'm02', 'processed_by' => 'model']];
        yield 'failed message with a source' => ['chk_chat_message_processed_by_done', 'chat_message', ['external_id' => 'm02', 'extraction_status' => 'failed', 'processed_by' => 'model']];

        yield 'queued run with a start' => ['chk_extraction_run_started', 'extraction_run', ['status' => 'queued', 'model' => null, 'finished_at' => null]];
        yield 'queued run with a model' => ['chk_extraction_run_started', 'extraction_run', ['status' => 'queued', 'started_at' => null, 'finished_at' => null]];
        yield 'running run without a start' => ['chk_extraction_run_started', 'extraction_run', ['status' => 'running', 'started_at' => null, 'finished_at' => null]];
        yield 'running run without a model' => ['chk_extraction_run_started', 'extraction_run', ['status' => 'running', 'model' => null, 'finished_at' => null]];
        yield 'running run with an end' => ['chk_extraction_run_finished', 'extraction_run', ['status' => 'running']];
        yield 'finished run without an end' => ['chk_extraction_run_finished', 'extraction_run', ['finished_at' => null]];
        yield 'message failed without a reason' => ['chk_extraction_run_message_error', 'extraction_run_message', ['outcome' => 'failed']];
        yield 'saved message with an error' => ['chk_extraction_run_message_error', 'extraction_run_message', ['error' => 'Немає результату']];

        yield 'work without an estimate line' => ['chk_proposal_work', 'proposal', ['estimate_line_id' => null]];
        yield 'work without a quantity' => ['chk_proposal_work', 'proposal', ['qty' => null]];
        yield 'extra work bound to an estimate line' => ['chk_proposal_extra', 'proposal', ['kind' => 'extra', 'description' => '4 інтернет-розетки']];
        yield 'extra work without a description' => ['chk_proposal_extra', 'proposal', ['kind' => 'extra', 'estimate_line_id' => null]];
        yield 'question without a text' => ['chk_proposal_question', 'proposal', ['kind' => 'question']];
        yield 'duplicate of nothing' => ['chk_proposal_duplicate', 'proposal', ['kind' => 'duplicate']];
        yield 'correction of nothing' => ['chk_proposal_correction', 'proposal', ['kind' => 'correction']];
        yield 'correction without a quantity' => ['chk_proposal_correction', 'proposal', ['kind' => 'correction', 'related_proposal_id' => self::EXISTING_PROPOSAL, 'qty' => null]];
        yield 'duplicate of itself' => ['chk_proposal_not_related_to_itself', 'proposal', ['id' => 2_000_000_000, 'kind' => 'duplicate', 'related_proposal_id' => 2_000_000_000]];
        yield 'no work without a reason' => ['chk_proposal_none', 'proposal', ['kind' => 'none']];
        yield 'proposal with zero quantity' => ['chk_proposal_qty', 'proposal', ['qty' => '0']];
        yield 'decided proposal without the time' => ['chk_proposal_decided_at', 'proposal', ['status' => 'confirmed']];
        yield 'pending proposal with the time of a decision' => ['chk_proposal_decided_at', 'proposal', ['decided_at' => self::NOW]];

        yield 'confirmed work with zero quantity' => ['chk_confirmed_work_qty', 'confirmed_work', ['qty' => '0']];
        yield 'acknowledged excess of zero' => ['chk_confirmed_work_over_estimate_qty', 'confirmed_work', ['over_estimate_qty' => '0']];

        yield 'extra work with zero quantity' => ['chk_extra_work_qty', 'extra_work', ['qty' => '0']];

        yield 'act number zero' => ['chk_act_number', 'act', ['number' => 0]];
        yield 'act with a negative VAT rate' => ['chk_act_vat_rate', 'act', ['vat_rate' => '-0.20', 'vat' => '-11.07', 'total_with_vat' => '44.27']];
        yield 'act with a negative total' => ['chk_act_total_without_vat', 'act', ['total_without_vat' => '-10', 'vat' => '-2', 'total_with_vat' => '-12']];
        yield 'draft with a sending time' => ['chk_act_status_times', 'act', ['sent_at' => self::NOW]];
        yield 'draft with an agreement time' => ['chk_act_status_times', 'act', ['agreed_at' => self::NOW]];
        yield 'sent act without the time' => ['chk_act_status_times', 'act', ['status' => 'sent']];
        yield 'act period backwards' => ['chk_act_period', 'act', ['date_from' => '2026-12-08']];
        yield 'agreed act that was never sent' => ['chk_act_status_times', 'act', ['status' => 'agreed', 'agreed_at' => self::NOW]];
        yield 'agreed act with a cancellation time' => ['chk_act_status_times', 'act', ['status' => 'agreed', 'sent_at' => self::NOW, 'agreed_at' => self::NOW, 'cancelled_at' => self::NOW]];
        yield 'cancelled act without the time' => ['chk_act_status_times', 'act', ['status' => 'cancelled']];
        yield 'act VAT summed by lines' => ['chk_act_vat', 'act', ['vat' => '11.06', 'total_with_vat' => '66.40']];
        yield 'act total that does not add up' => ['chk_act_total', 'act', ['total_with_vat' => '66.40']];

        yield 'act line with zero quantity' => ['chk_act_line_qty', 'act_line', ['qty' => '0', 'amount' => '0']];
        yield 'act line with a negative price' => ['chk_act_line_price', 'act_line', ['qty' => '1', 'price' => '-1', 'amount' => '-1']];
        yield 'act line amount rounded down' => ['chk_act_line_amount', 'act_line', ['amount' => '598.88']];
    }

    public function testMessageIsInARunOnce(): void
    {
        $this->insert('extraction_run_message', $this->row('extraction_run_message'));

        $this->expectException(DriverException::class);
        $this->expectExceptionMessageMatches('/"uniq_extraction_run_message"/');

        $this->insert('extraction_run_message', $this->row('extraction_run_message'));
    }

    public function testEstimateHasOneActiveRun(): void
    {
        $active = [...$this->row('extraction_run'), 'status' => 'running', 'finished_at' => null];
        $this->insert('extraction_run', $active);

        $this->expectException(DriverException::class);
        $this->expectExceptionMessageMatches('/"uniq_extraction_run_active"/');

        $this->insert('extraction_run', [...$active, 'status' => 'queued', 'model' => null, 'started_at' => null]);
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

    public function testProposalBecomesOneExtraWork(): void
    {
        $this->insert('extra_work', $this->row('extra_work'));

        $this->expectException(DriverException::class);
        $this->expectExceptionMessageMatches('/"uniq_extra_work_proposal"/');

        $this->insert('extra_work', $this->row('extra_work'));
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
        yield 'outcome of a message' => ['chk_extraction_run_message_outcome', MessageOutcome::class];
        yield 'message status' => ['chk_chat_message_extraction_status', MessageExtractionStatus::class];
        yield 'message source' => ['chk_chat_message_processed_by', MessageProcessor::class];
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
            'estimate' => ['object_name' => 'Test object', 'currency' => 'UAH', 'vat_rate' => '0.20'],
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
            'extraction_run' => ['estimate_id' => $this->estimateId, 'model' => 'test', 'status' => 'ok', 'created_at' => self::NOW, 'started_at' => self::NOW, 'finished_at' => self::NOW],
            'extraction_run_message' => ['extraction_run_id' => $this->runId, 'chat_message_id' => $this->messageId, 'outcome' => 'saved'],
            'confirmed_work' => ['proposal_id' => $this->proposalId, 'estimate_line_id' => $this->lineId, 'qty' => '40', 'confirmed_at' => self::NOW],
            'extra_work' => ['proposal_id' => $this->proposalId, 'description' => '3 датчики руху', 'unit' => 'шт', 'qty' => '3', 'created_at' => self::NOW],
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
     * @param array<string, scalar|null> $changes
     */
    private function insertChanged(string $table, array $changes): void
    {
        $changes = array_map(fn ($value) => self::EXISTING_PROPOSAL === $value ? $this->proposalId : $value, $changes);

        $this->insert($table, [...$this->row($table), ...$changes]);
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
