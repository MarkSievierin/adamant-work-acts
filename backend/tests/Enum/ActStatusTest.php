<?php

declare(strict_types=1);

namespace App\Tests\Enum;

use App\Enum\ActStatus;
use PHPUnit\Framework\TestCase;

final class ActStatusTest extends TestCase
{
    public function testOnlyFourTransitionsAreAllowed(): void
    {
        $allowed = [];
        foreach (ActStatus::cases() as $from) {
            foreach (ActStatus::cases() as $to) {
                if ($from->canChangeTo($to)) {
                    $allowed[] = $from->value.' -> '.$to->value;
                }
            }
        }

        self::assertEqualsCanonicalizing(['draft -> sent', 'draft -> cancelled', 'sent -> agreed', 'sent -> cancelled'], $allowed);
    }
}
