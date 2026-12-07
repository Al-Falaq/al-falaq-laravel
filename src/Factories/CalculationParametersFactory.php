<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Factories;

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
use AlFalaq\AlFalaq\Prayer\ValueObjects\CalculationParameters;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerAdjustments;
use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\Laravel\Contracts\AlFalaqConfiguration;

final class CalculationParametersFactory
{
    private const KEYS = [
        'method', 'madhab', 'high_latitude_rule', 'polar_circle_rule',
        'fajr_angle', 'isha', 'maghrib', 'elevation_m', 'ramadan', 'adjustments',
    ];

    public function __construct(private readonly AlFalaqConfiguration $configuration) {}

    /**
     * @param  array<string, mixed>  $overrides
     */
    public function from(array $overrides = []): CalculationParameters
    {
        $method = $this->methodFrom($overrides['method'] ?? null) ?? $this->configuration->method();
        $base = $method->defaultParameters();

        $configured = [
            'madhab' => $this->configuration->madhab(),
            'high_latitude_rule' => $this->configuration->highLatitudeRule(),
            'polar_circle_rule' => $this->configuration->polarCircleRule(),
            'fajr_angle' => $this->configuration->fajrAngle(),
            'isha' => $this->configuration->isha(),
            'maghrib' => $this->configuration->maghrib(),
            'elevation_m' => $this->configuration->elevationM(),
            'ramadan' => $this->configuration->isRamadan(),
            'adjustments' => $this->configuration->adjustments(),
        ];

        return $this->apply($base, array_merge($configured, $this->normalise($overrides)));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    public function for(string|CalculationMethod $method, array $overrides = []): CalculationParameters
    {
        return $this->from(array_merge($overrides, ['method' => $method]));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function normalise(array $overrides): array
    {
        foreach (array_keys($overrides) as $key) {
            if (! in_array($key, self::KEYS, true)) {
                throw new ValidationException(sprintf('Unknown parameters.%s override.', $key));
            }
        }

        $out = $overrides;

        if (isset($out['method'])) {
            $out['method'] = $this->methodFrom($out['method']);
        }
        if (isset($out['madhab'])) {
            $out['madhab'] = $this->enum($out['madhab'], Madhab::class, 'madhab');
        }
        if (isset($out['high_latitude_rule'])) {
            $out['high_latitude_rule'] = $this->enum(
                $out['high_latitude_rule'],
                HighLatitudeRule::class,
                'high_latitude_rule',
            );
        }
        if (isset($out['polar_circle_rule'])) {
            $out['polar_circle_rule'] = $this->enum(
                $out['polar_circle_rule'],
                PolarCircleRule::class,
                'polar_circle_rule',
            );
        }
        if (array_key_exists('fajr_angle', $out) && $out['fajr_angle'] !== null) {
            $out['fajr_angle'] = $this->floatValue($out['fajr_angle'], 'fajr_angle');
        }
        if (isset($out['isha'])) {
            $out['isha'] = $this->isha($out['isha']);
        }
        if (isset($out['maghrib'])) {
            $out['maghrib'] = $this->maghrib($out['maghrib']);
        }
        if (array_key_exists('elevation_m', $out) && $out['elevation_m'] !== null) {
            $out['elevation_m'] = $this->floatValue($out['elevation_m'], 'elevation_m');
        }
        if (array_key_exists('ramadan', $out) && ! is_bool($out['ramadan'])) {
            throw new ValidationException('Invalid parameters.ramadan: expected bool.');
        }
        if (array_key_exists('adjustments', $out)) {
            $out['adjustments'] = $this->adjustments($out['adjustments']);
        }

        return $out;
    }

    /** @param array<string, mixed> $values */
    private function apply(CalculationParameters $parameters, array $values): CalculationParameters
    {
        $madhab = $values['madhab'] ?? null;
        if ($madhab instanceof Madhab) {
            $parameters = $parameters->withMadhab($madhab);
        }

        $highLatitude = $values['high_latitude_rule'] ?? null;
        if ($highLatitude instanceof HighLatitudeRule) {
            $parameters = $parameters->withHighLatitudeRule($highLatitude);
        }

        $polarCircle = $values['polar_circle_rule'] ?? null;
        if ($polarCircle instanceof PolarCircleRule) {
            $parameters = $parameters->withPolarCircleRule($polarCircle);
        }

        $fajr = $values['fajr_angle'] ?? null;
        if (is_int($fajr) || is_float($fajr)) {
            $parameters = $parameters->withFajrAngle((float) $fajr);
        }

        $isha = $values['isha'] ?? null;
        if ($isha instanceof IshaRule) {
            $parameters = $parameters->withIshaRule($isha);
        }

        $maghrib = $values['maghrib'] ?? null;
        if ($maghrib instanceof MaghribRule) {
            $parameters = $parameters->withMaghribRule($maghrib);
        }

        $elevation = $values['elevation_m'] ?? null;
        if (is_int($elevation) || is_float($elevation)) {
            $parameters = $parameters->withElevationM((float) $elevation);
        }

        $ramadan = $values['ramadan'] ?? null;
        if (is_bool($ramadan)) {
            $parameters = $parameters->withRamadan($ramadan);
        }

        $adjustments = $values['adjustments'] ?? null;
        if ($adjustments instanceof PrayerAdjustments) {
            $parameters = $parameters->withAdjustments($adjustments);
        }

        return $parameters;
    }

    private function methodFrom(mixed $value): ?CalculationMethod
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof CalculationMethod) {
            return $value;
        }

        return $this->enum($value, CalculationMethod::class, 'method');
    }

    /**
     * @template T of \BackedEnum
     *
     * @param  class-string<T>  $enum
     * @return T
     */
    private function enum(mixed $value, string $enum, string $key): \BackedEnum
    {
        if (! is_string($value)) {
            throw new ValidationException(sprintf('Invalid parameters.%s: expected string.', $key));
        }

        return $enum::tryFrom($value)
            ?? throw new ValidationException(sprintf('Invalid parameters.%s: %s.', $key, $value));
    }

    private function floatValue(mixed $value, string $key): float
    {
        if (! is_int($value) && ! is_float($value)) {
            throw new ValidationException(sprintf('Invalid parameters.%s: expected number.', $key));
        }

        return (float) $value;
    }

    private function isha(mixed $value): IshaRule
    {
        if (! is_array($value) || ! isset($value['type'])) {
            throw new ValidationException('Invalid parameters.isha: expected rule array.');
        }

        return match ($value['type']) {
            'angle' => new AngleIsha($this->floatValue($value['angle'] ?? null, 'isha.angle')),
            'interval' => new IntervalIsha($this->intValue($value['minutes'] ?? null, 'isha.minutes')),
            default => throw new ValidationException('Invalid parameters.isha.type.'),
        };
    }

    private function maghrib(mixed $value): MaghribRule
    {
        if (! is_array($value) || ! isset($value['type'])) {
            throw new ValidationException('Invalid parameters.maghrib: expected rule array.');
        }

        return match ($value['type']) {
            'angle' => new AngleMaghrib($this->floatValue($value['angle'] ?? null, 'maghrib.angle')),
            'interval' => new MinutesAfterSunsetMaghrib(
                $this->intValue($value['minutes'] ?? null, 'maghrib.minutes'),
            ),
            default => throw new ValidationException('Invalid parameters.maghrib.type.'),
        };
    }

    private function intValue(mixed $value, string $key): int
    {
        if (! is_int($value)) {
            throw new ValidationException(sprintf('Invalid parameters.%s: expected int.', $key));
        }

        return $value;
    }

    private function adjustments(mixed $value): PrayerAdjustments
    {
        if (! is_array($value)) {
            throw new ValidationException('Invalid parameters.adjustments: expected array.');
        }

        $adjustments = PrayerAdjustments::empty();

        foreach ($value as $prayer => $minutes) {
            $case = is_string($prayer) ? Prayer::tryFrom($prayer) : null;

            if ($case === null || ! is_int($minutes)) {
                throw new ValidationException(sprintf('Invalid parameters.adjustments: %s.', (string) $prayer));
            }

            $adjustments = $adjustments->with($case, $minutes);
        }

        return $adjustments;
    }
}
