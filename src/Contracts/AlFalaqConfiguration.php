<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Contracts;

use AlFalaq\AlFalaq\Hijri\Enums\MabimsCountry;
use AlFalaq\AlFalaq\Prayer\Contracts\IshaRule;
use AlFalaq\AlFalaq\Prayer\Contracts\MaghribRule;
use AlFalaq\AlFalaq\Prayer\Enums\CalculationMethod;
use AlFalaq\AlFalaq\Prayer\Enums\HighLatitudeRule;
use AlFalaq\AlFalaq\Prayer\Enums\Madhab;
use AlFalaq\AlFalaq\Prayer\Enums\PolarCircleRule;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerAdjustments;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;

interface AlFalaqConfiguration
{
    /** Resolved calculation method preset. */
    public function method(): CalculationMethod;

    /** Resolved Asr juristic school. */
    public function madhab(): Madhab;

    /** Resolved high-latitude night-splitting rule. */
    public function highLatitudeRule(): HighLatitudeRule;

    /** Resolved polar-circle fallback strategy. */
    public function polarCircleRule(): PolarCircleRule;

    /** Configured Fajr angle, or null to keep the method preset. */
    public function fajrAngle(): ?float;

    /** Configured Isha rule, or null to keep the method preset. */
    public function isha(): ?IshaRule;

    /** Configured Maghrib rule, or null to keep the method preset. */
    public function maghrib(): ?MaghribRule;

    /** Observer elevation above sea level in metres. */
    public function elevationM(): float;

    /** Whether Umm al-Qura Ramadan mode is enabled. */
    public function isRamadan(): bool;

    /** Caller-level per-prayer minute adjustments. */
    public function adjustments(): PrayerAdjustments;

    /** Configured default observer coordinates, when present. */
    public function coordinates(): ?Coordinates;

    /** Display and date-interpretation zone. */
    public function timezone(): \DateTimeZone;

    /** Configured Qibla calculation model key. */
    public function qiblaModel(): string;

    /** Configured Hijri calendar key. */
    public function calendarKey(): string;

    /** Resolved MABIMS country used by Mabims calendars. */
    public function mabimsCountry(): MabimsCountry;

    /**
     * Normalised monthly-timetable cache settings.
     *
     * @return array{enabled: bool, store: string|null, ttl: int|null, prefix: string}
     */
    public function cache(): array;
}
