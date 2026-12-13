<?php

declare(strict_types=1);

namespace App\Tests\Extraction;

use App\Extraction\ClaudeModel;
use App\Extraction\LanguageModel;
use App\Extraction\LanguageModelFactory;
use App\Extraction\NotConnectedModel;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class LanguageModelFactoryTest extends TestCase
{
    public function testAKeyConnectsTheConfiguredModel(): void
    {
        $model = self::model(' key ', 'claude-test');

        self::assertInstanceOf(ClaudeModel::class, $model);
        self::assertSame('claude-test', $model->name());
    }

    #[TestWith([''])]
    #[TestWith(['  '])]
    public function testWithoutAKeyNothingIsConnected(string $key): void
    {
        self::assertInstanceOf(NotConnectedModel::class, self::model($key, 'claude-test'));
    }

    private static function model(string $key, string $name): LanguageModel
    {
        return (new LanguageModelFactory(new NotConnectedModel(), $key, $name))->create();
    }
}
