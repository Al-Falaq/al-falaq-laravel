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
    public function method(): CalculationMethod;

    public function madhab(): Madhab;

    public function highLatitudeRule(): HighLatitudeRule;

    public function polarCircleRule(): PolarCircleRule;

    public function fajrAngle(): ?float;

    public function isha(): ?IshaRule;

    public function maghrib(): ?MaghribRule;

    public function elevationM(): float;

    public function isRamadan(): bool;

    public function adjustments(): PrayerAdjustments;

    public function coordinates(): ?Coordinates;

    public function timezone(): \DateTimeZone;

    public function qiblaModel(): string;

    public function calendarKey(): string;

    public function mabimsCountry(): MabimsCountry;

    /**
     * @return array{enabled: bool, store: string|null, ttl: int|null, prefix: string}
     */
    public function cache(): array;
}
