<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Facades;

use AlFalaq\AlFalaq\Hijri\Contracts\HijriCalendar;
use AlFalaq\AlFalaq\Hijri\Contracts\OffsetStore;
use AlFalaq\AlFalaq\Hijri\ValueObjects\HijriCalculationOutcome;
use AlFalaq\AlFalaq\Hijri\ValueObjects\HijriDate;
use AlFalaq\AlFalaq\Prayer\ValueObjects\CalculationParameters;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Laravel\Services\HijriService;
use Illuminate\Support\Facades\Facade;

/**
 * Thin front door to instant → Hijri date conversion.
 *
 * @method static HijriDate hijri(\DateTimeInterface|string $instant, string|HijriCalendar|null $calendar = null, Coordinates|array<int, mixed>|null $coordinates = null, CalculationParameters|array<string, mixed>|null $parameters = null, bool $sunset = false, ?OffsetStore $offsets = null, ?\DateTimeZone $zone = null)
 * @method static HijriCalculationOutcome hijriWithMetadata(\DateTimeInterface|string $instant, string|HijriCalendar|null $calendar = null, Coordinates|array<int, mixed>|null $coordinates = null, CalculationParameters|array<string, mixed>|null $parameters = null, bool $sunset = false, ?OffsetStore $offsets = null, ?\DateTimeZone $zone = null)
 *
 * @see HijriService
 */
final class Hijri extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return HijriService::class;
    }
}
