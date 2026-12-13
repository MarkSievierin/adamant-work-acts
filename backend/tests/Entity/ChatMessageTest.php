<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\ChatImport;
use App\Entity\ChatMessage;
use App\Entity\Estimate;
use App\Enum\MessageExtractionStatus;
use App\Enum\MessageProcessor;
use BcMath\Number;
use PHPUnit\Framework\TestCase;

final class ChatMessageTest extends TestCase
{
    public function testForwardWithAnotherTextIsNotACopy(): void
    {
        $estimate = new Estimate('Test', 'UAH', new Number('0.20'));
        $now = new \DateTimeImmutable('2026-12-07T18:00:00+02:00');
        $import = new ChatImport($estimate, 'chat.json', $now);
        $source = ['author' => 'petro', 'sent_at' => '2026-12-07T16:00:00+00:00'];
        $original = new ChatMessage($estimate, $import, 'Test', 'm05', 'petro', $now, '40 м');

        self::assertTrue($original->isCopyOf(new ChatMessage($estimate, $import, 'Test', 'm15', 'ivan', $now, '40 м', $source)));
        self::assertFalse($original->isCopyOf(new ChatMessage($estimate, $import, 'Test', 'm16', 'ivan', $now, '35 м', $source)));
    }

    public function testTheFirstSourceStays(): void
    {
        $estimate = new Estimate('Test', 'UAH', new Number('0.20'));
        $now = new \DateTimeImmutable('2026-12-07T18:00:00+02:00');
        $message = new ChatMessage($estimate, new ChatImport($estimate, 'chat.json', $now), 'Test', 'm05', 'petro', $now, 'Текст');
        self::assertNull($message->processedBy);

        $message->finish(MessageProcessor::Model);
        $message->finish(MessageProcessor::Engineer);

        self::assertSame(MessageExtractionStatus::Done, $message->extractionStatus);
        self::assertSame(MessageProcessor::Model, $message->processedBy);
    }

    public function testProcessedMessageDoesNotFail(): void
    {
        $estimate = new Estimate('Test', 'UAH', new Number('0.20'));
        $now = new \DateTimeImmutable('2026-12-07T18:00:00+02:00');
        $message = new ChatMessage($estimate, new ChatImport($estimate, 'chat.json', $now), 'Test', 'm05', 'petro', $now, 'Текст');

        $message->fail();
        self::assertSame(MessageExtractionStatus::Failed, $message->extractionStatus);

        $message->finish(MessageProcessor::Engineer);
        $message->fail();
        self::assertSame(MessageExtractionStatus::Done, $message->extractionStatus);
    }
}
