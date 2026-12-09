<?php

declare(strict_types=1);

namespace AlFalaq\Laravel;

use AlFalaq\AlFalaq\Hijri\Enums\MabimsCountry;
use AlFalaq\AlFalaq\Prayer\Contracts\IshaRule;
use AlFalaq\AlFalaq\Prayer\Contracts\MaghribRule;
use AlFalaq\AlFalaq\Prayer\Enums\CalculationMethod;
use AlFalaq\AlFalaq\Prayer\Enums\HighLatitudeRule;
use AlFalaq\AlFalaq\Prayer\Enums\Madhab;
use AlFalaq\AlFalaq\Prayer\Enums\PolarCircleRule;
use AlFalaq\AlFalaq\Prayer\Enums\Prayer;
use AlFalaq\AlFalaq\Prayer\Strategies\AngleIsha;
use AlFalaq\AlFalaq\Prayer\Strategies\AngleMaghrib;
use AlFalaq\AlFalaq\Prayer\Strategies\IntervalIsha;
use AlFalaq\AlFalaq\Prayer\Strategies\MinutesAfterSunsetMaghrib;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerAdjustments;
use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Laravel\Contracts\AlFalaqConfiguration as ConfigurationContract;
use AlFalaq\Laravel\Factories\CoordinatesFactory;
use Illuminate\Contracts\Config\Repository;

final class AlFalaqConfiguration implements ConfigurationContract
{
    /** @var array<string, mixed> */
    private array $values;

    public function __construct(Repository $repository)
    {
        /** @var array<string, mixed> $values */
        $values = $repository->get('alfalaq', []);
        $this->values = $values;
    }

    public function method(): CalculationMethod
    {
        $value = $this->requireString('method');

        return CalculationMethod::tryFrom($value)
            ?? throw $this->invalid('method', $value);
    }

    public function madhab(): Madhab
    {
        $value = $this->requireString('madhab');

        return Madhab::tryFrom($value) ?? throw $this->invalid('madhab', $value);
    }

    public function highLatitudeRule(): HighLatitudeRule
    {
        $value = $this->requireString('high_latitude_rule');

        return HighLatitudeRule::tryFrom($value)
            ?? throw $this->invalid('high_latitude_rule', $value);
    }

    public function polarCircleRule(): PolarCircleRule
    {
        $value = $this->requireString('polar_circle_rule');

        return PolarCircleRule::tryFrom($value)
            ?? throw $this->invalid('polar_circle_rule', $value);
    }

    public function fajrAngle(): ?float
    {
        return $this->optionalFloat('fajr_angle');
    }

    public function isha(): ?IshaRule
    {
        $raw = $this->rawRule('isha');

        if ($raw === null) {
            return null;
        }

        return match ($raw['type']) {
            'angle' => new AngleIsha($this->ruleFloat('isha', $raw, 'angle')),
            'interval' => new IntervalIsha($this->ruleInt('isha', $raw, 'minutes')),
            default => throw $this->invalid('isha', $raw),
        };
    }

    public function maghrib(): ?MaghribRule
    {
        $raw = $this->rawRule('maghrib');

        if ($raw === null) {
            return null;
        }

        return match ($raw['type']) {
            'angle' => new AngleMaghrib($this->ruleFloat('maghrib', $raw, 'angle')),
            'interval' => new MinutesAfterSunsetMaghrib(
                $this->ruleInt('maghrib', $raw, 'minutes'),
            ),
            default => throw $this->invalid('maghrib', $raw),
        };
    }

    public function elevationM(): float
    {
        return $this->requireFloat('elevation_m');
    }

    public function isRamadan(): bool
    {
        $value = $this->values['ramadan'] ?? false;

        if (! is_bool($value)) {
            throw $this->invalid('ramadan', $value);
        }

        return $value;
    }

    public function adjustments(): PrayerAdjustments
    {
        $raw = $this->values['adjustments'] ?? [];

        if (! is_array($raw)) {
            throw $this->invalid('adjustments', $raw);
        }

        $adjustments = PrayerAdjustments::empty();

        foreach ($raw as $prayer => $minutes) {
            $case = is_string($prayer) ? Prayer::tryFrom($prayer) : null;

            if ($case === null || ! is_int($minutes)) {
                throw $this->invalid('adjustments', $raw);
            }

            $adjustments = $adjustments->with($case, $minutes);
        }

        return $adjustments;
    }

    public function coordinates(): ?Coordinates
    {
        $raw = $this->values['coordinates'] ?? null;

        if ($raw === null) {
            return null;
        }

        if (! is_array($raw)) {
            throw $this->invalid('coordinates', $raw);
        }

        return CoordinatesFactory::fromPair($raw, 'alfalaq.coordinates');
    }

    public function timezone(): \DateTimeZone
    {
        $name = $this->requireString('timezone');

        try {
            return new \DateTimeZone($name);
        } catch (\Exception) {
            throw $this->invalid('timezone', $name);
        }
    }

    public function qiblaModel(): string
    {
        $model = $this->requireString('qibla');

        return match ($model) {
            'spherical', 'wgs84' => $model,
            default => throw $this->invalid('qibla', $model),
        };
    }

    public function calendarKey(): string
    {
        $key = $this->requireString('calendar');

        if ($key !== 'tabular' && $key !== 'uqu' && ! str_starts_with($key, 'mabims:')) {
            throw $this->invalid('calendar', $key);
        }

        if (str_starts_with($key, 'mabims:')) {
            $this->mabimsFromKey($key, 'calendar');
        }

        return $key;
    }

    public function mabimsCountry(): MabimsCountry
    {
        return $this->mabimsFromKey($this->requireString('mabims_country'));
    }

    /**
     * @return array{enabled: bool, store: string|null, ttl: int|null, prefix: string}
     */
    public function cache(): array
    {
        $raw = $this->values['cache'] ?? [];

        if (! is_array($raw)) {
            throw $this->invalid('cache', $raw);
        }

        $enabled = $raw['enabled'] ?? false;
        $store = $raw['store'] ?? null;
        $ttl = $raw['ttl'] ?? null;
        $prefix = $raw['prefix'] ?? 'alfalaq:';

        if (! is_bool($enabled) || ($store !== null && ! is_string($store))
            || ($ttl !== null && (! is_int($ttl) || $ttl < 1)) || ! is_string($prefix)) {
            throw $this->invalid('cache', $raw);
        }

        return ['enabled' => $enabled, 'store' => $store, 'ttl' => $ttl, 'prefix' => $prefix];
    }

    private function mabimsFromKey(string $key, string $sourceKey = 'mabims_country'): MabimsCountry
    {
        $code = str_starts_with($key, 'mabims:') ? substr($key, 7) : $key;

        return MabimsCountry::tryFrom(strtoupper($code))
            ?? throw $this->invalid($sourceKey, $key);
    }

    private function requireString(string $key): string
    {
        $value = $this->values[$key] ?? null;

        if (! is_string($value)) {
            throw $this->invalid($key, $value);
        }

        return $value;
    }

    private function requireFloat(string $key): float
    {
        $value = $this->values[$key] ?? null;

        if (! is_int($value) && ! is_float($value)) {
            throw $this->invalid($key, $value);
        }

        return (float) $value;
    }

    private function optionalFloat(string $key): ?float
    {
        $value = $this->values[$key] ?? null;

        if ($value === null) {
            return null;
        }

        if (! is_int($value) && ! is_float($value)) {
            throw $this->invalid($key, $value);
        }

        return (float) $value;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function rawRule(string $key): ?array
    {
        $raw = $this->values[$key] ?? null;

        if ($raw === null) {
            return null;
        }

        if (! is_array($raw) || ! isset($raw['type'])) {
            throw $this->invalid($key, $raw);
        }

        /** @var array<string, mixed> $raw */
        return $raw;
    }

    /** @param array<string, mixed> $raw */
    private function ruleFloat(string $key, array $raw, string $field): float
    {
        $value = $raw[$field] ?? null;

        if (! is_int($value) && ! is_float($value)) {
            throw $this->invalid($key, $raw);
        }

        return (float) $value;
    }

    /** @param array<string, mixed> $raw */
    private function ruleInt(string $key, array $raw, string $field): int
    {
        $value = $raw[$field] ?? null;

        if (! is_int($value)) {
            throw $this->invalid($key, $raw);
        }

        return $value;
    }

    private function invalid(string $key, mixed $value): ValidationException
    {
        return new ValidationException(sprintf(
            'Invalid alfalaq.%s: %s.',
            $key,
            is_scalar($value) ? (string) $value : get_debug_type($value),
        ));
    }
}
