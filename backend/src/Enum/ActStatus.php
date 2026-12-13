<?php

declare(strict_types=1);

namespace App\Enum;

enum ActStatus: string
{
    case Draft = 'draft';
    case Sent = 'sent';
    case Agreed = 'agreed';
    case Cancelled = 'cancelled';

    /**
     * The only list of allowed transitions.
     */
    public function canChangeTo(self $next): bool
    {
        return match ($this) {
            self::Draft => \in_array($next, [self::Sent, self::Cancelled], true),
            self::Sent => \in_array($next, [self::Agreed, self::Cancelled], true),
            self::Agreed, self::Cancelled => false,
        };
    }

    /**
     * The name of the status for the engineer, as in the task.
     */
    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Чернетка',
            self::Sent => 'Відправлено замовнику',
            self::Agreed => 'Узгоджено із замовником',
            self::Cancelled => 'Скасовано',
        };
    }
}
