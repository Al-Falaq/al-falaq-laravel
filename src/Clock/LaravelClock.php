<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Clock;

use AlFalaq\Laravel\Contracts\Clock;
use Illuminate\Support\Facades\Date;

final class LaravelClock implements Clock
{
    public function nowUtc(): \DateTimeImmutable
    {
        $now = Date::now('UTC')->toImmutable();

        if ($now->getOffset() !== 0) {
            throw new \RuntimeException('LaravelClock must return a zero-offset UTC instant.');
        }

        return $now;
    }
}
