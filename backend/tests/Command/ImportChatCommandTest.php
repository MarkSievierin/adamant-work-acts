<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Tests\Application\Volume\VolumeTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

final class ImportChatCommandTest extends VolumeTestCase
{
    private const string FILE = __DIR__.'/../../data/povidomlennya.json';

    public function testImportsTheFileTwice(): void
    {
        self::assertStringContainsString('New: 20, skipped: 0, conflicts: 0. Forwards: 1 linked, 0 without an original.', $this->import(self::FILE, 0));
        self::assertStringContainsString('New: 0, skipped: 20, conflicts: 0. Forwards: 0 linked', $this->import(self::FILE, 0));
    }

    public function testShowsTheReasonOfARefusal(): void
    {
        self::assertStringContainsString('Це не експорт чату', $this->import(__DIR__.'/../../data/koshtorys.json', 1));
    }

    private function import(string $file, int $expectedExitCode): string
    {
        self::assertNotNull(self::$kernel);
        $tester = new CommandTester((new Application(self::$kernel))->find('app:import-chat'));
        self::assertSame($expectedExitCode, $tester->execute(['file' => $file]));

        return $tester->getDisplay();
    }
}
