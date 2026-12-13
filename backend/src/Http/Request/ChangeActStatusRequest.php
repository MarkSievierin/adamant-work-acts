<?php

declare(strict_types=1);

namespace App\Http\Request;

use App\Enum\ActStatus;

final readonly class ChangeActStatusRequest
{
    public function __construct(public ActStatus $status)
    {
    }
}
