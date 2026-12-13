<?php

declare(strict_types=1);

namespace App\Http;

final class Id
{
    /** Always fits into the integer of PostgreSQL: a larger one would be an unexpected error and not a 404. */
    public const string PATTERN = '[1-9]\d{0,8}';
}
