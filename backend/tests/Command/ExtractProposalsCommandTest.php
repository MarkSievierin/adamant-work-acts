<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Application\Extraction\RunExtraction;
use App\Extraction\LanguageModel;
use App\Extraction\ModelUnavailable;
use App\Tests\Application\Volume\VolumeTestCase;
use App\Tests\Extraction\FakeModel;
use Doctrine\DBAL\DriverManager;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

final class ExtractProposalsCommandTest extends VolumeTestCase
{
    /**
     * No fake here: this is how the application works without a key.
     */
    public function testNoModelIsConnected(): void
    {
        $this->pendingMessage('m03');

        $output = $this->extract();

        self::assertStringContainsString('failed. Messages saved: 0, failed: 1, processed meanwhile: 0, left for the next run: 0.', $output);
        self::assertStringContainsString('Мовну модель не підключено', $output);
        self::assertSame(
            ['model' => 'not-connected', 'status' => 'failed', 'raw_response' => null],
            $this->connection->fetchAssociative('SELECT model, status, raw_response FROM extraction_run'),
        );
        self::assertSame('failed', $this->connection->fetchOne('SELECT extraction_status FROM chat_message'));
    }

    public function testShowsTheReasonOfEachFailure(): void
    {
        $saved = $this->pendingMessage('m03');
        $this->pendingMessage('m07');
        $this->answer(\sprintf('{"messages": [{"message": %d, "proposals": [{"kind": "work", "line": 1, "qty": 35}]}]}', $saved));

        $output = $this->extract();

        self::assertStringContainsString('partial. Messages saved: 1, failed: 1', $output);
        self::assertStringContainsString('m07 (Чат): У відповіді моделі немає результату', $output);
    }

    public function testTheSameReasonIsShownOnce(): void
    {
        $this->pendingMessage('m03');
        $this->pendingMessage('m07');
        $this->answer("\xD0");

        $output = $this->extract();

        self::assertSame(1, substr_count($output, 'm03'));
        self::assertStringContainsString('m03 (Чат), m07 (Чат): Відповідь моделі', $output);
    }

    public function testTextsAreNotConsoleMarkup(): void
    {
        $this->pendingMessage('<fg=bad>m03</>');
        $this->answer('{"messages": []}');

        self::assertStringContainsString('<fg=bad>m03</> (Чат)', $this->extract());
    }

    public function testErrorOfTheModelIsShownAsItIs(): void
    {
        $this->pendingMessage('m03');
        $this->answer(new ModelUnavailable('<fg=bad>timeout</>'));

        self::assertStringContainsString('[WARNING] <fg=bad>timeout</>', $this->extract());
    }

    public function testNothingToExtract(): void
    {
        self::assertStringContainsString('Nothing to extract', $this->extract());
    }

    public function testAnotherExtractionIsActive(): void
    {
        $this->pendingMessage('m03');
        $other = DriverManager::getConnection($this->connection->getParams());
        $other->executeQuery('SELECT pg_advisory_lock(?)', [RunExtraction::LOCK]);

        try {
            self::assertStringContainsString('Розбір уже триває', $this->extract(expectedExitCode: 1));
        } finally {
            $other->close();
        }
    }

    private function answer(string|ModelUnavailable $answer): void
    {
        $model = new FakeModel();
        $model->willAnswer($answer);
        self::getContainer()->set(LanguageModel::class, $model);
    }

    private function pendingMessage(string $externalId): int
    {
        $this->connection->insert('chat_message', [
            'estimate_id' => $this->estimateId(),
            'chat_import_id' => $this->connection->fetchOne('SELECT max(id) FROM chat_import'),
            'chat' => 'Чат', 'external_id' => $externalId, 'author' => 'petro', 'sent_at' => '2026-12-01T18:10:00+02:00',
            'text' => 'Текст', 'attachments' => '[]', 'extraction_status' => 'pending',
        ]);

        return (int) $this->connection->lastInsertId();
    }

    private function extract(int $expectedExitCode = 0): string
    {
        self::assertNotNull(self::$kernel);
        $tester = new CommandTester((new Application(self::$kernel))->find('app:extract-proposals'));
        self::assertSame($expectedExitCode, $tester->execute([]), $tester->getDisplay());

        return $tester->getDisplay();
    }
}
