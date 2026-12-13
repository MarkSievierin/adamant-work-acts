<?php

declare(strict_types=1);

namespace App\Rule;

use BcMath\Number;

final class Money
{
    /**
     * The first amount that does not fit into numeric(14,2).
     */
    public static function limit(): Number
    {
        return new Number('1000000000000');
    }
}
