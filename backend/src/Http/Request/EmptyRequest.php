<?php

declare(strict_types=1);

namespace App\Http\Request;

/**
 * For an action without data. A field that is sent anyway is refused and not ignored, as everywhere.
 */
final readonly class EmptyRequest
{
}
