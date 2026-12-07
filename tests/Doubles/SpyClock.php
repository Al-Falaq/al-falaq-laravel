<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests\Doubles;

use AlFalaq\Laravel\Contracts\Clock;

final class SpyClock implements Clock
{
    public static int $calls = 0;

    public function nowUtc(): \DateTimeImmutable
    {
        self::$calls++;

        return new \DateTimeImmutable('2025-03-01 12:34:56', new \DateTimeZone('UTC'));
    }
}
