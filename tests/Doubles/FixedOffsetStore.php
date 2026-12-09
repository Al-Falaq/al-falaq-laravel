<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests\Doubles;

use AlFalaq\AlFalaq\Hijri\Contracts\HijriCalendar;
use AlFalaq\AlFalaq\Hijri\Contracts\OffsetStore;
use AlFalaq\AlFalaq\Hijri\ValueObjects\HijriDate;

final readonly class FixedOffsetStore implements OffsetStore
{
    public function __construct(private int $days = 1) {}

    public function offsetDaysFor(HijriDate $date, HijriCalendar $calendar): int
    {
        return $this->days;
    }
}
