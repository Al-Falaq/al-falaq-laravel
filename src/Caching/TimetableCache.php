<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Caching;

use AlFalaq\AlFalaq\Prayer\Enums\CalculationMethod;
use AlFalaq\AlFalaq\Prayer\Services\TimetableService;
use AlFalaq\AlFalaq\Prayer\ValueObjects\CalculationParameters;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerSchedule;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\LibraryVersion;
use Illuminate\Contracts\Cache\Factory;
use Illuminate\Contracts\Cache\Repository;
use Psr\Log\LoggerInterface;

/** Opt-in, version-complete cache for compact monthly timetables. */
final readonly class TimetableCache
{
    public const DEFAULT_BINDING_KEY = 'alfalaq.timetable.default_binding';

    public function __construct(
        private Factory $cache,
        private DefaultTimetableMarker $defaultMarker,
        private LoggerInterface $logger,
        private string $packageVersion,
    ) {}

    /**
     * Build the canonical SHA-256 cache key for one timetable request.
     *
     * @return string Fully prefixed key.
     */
    public function key(
        Coordinates $coordinates,
        int $year,
        int $month,
        CalculationParameters $parameters,
        ?string $discriminator,
        string $prefix,
    ): string {
        $input = [
            'coordinates' => $coordinates->toArray(),
            'year' => $year,
            'month' => $month,
            'parameters' => $parameters->toArray(),
            'library_version' => LibraryVersion::CURRENT,
            'method_source_version' => CalculationMethod::SOURCE_VERSION,
            'package_version' => $this->packageVersion,
            'discriminator' => $discriminator,
        ];

        return $prefix.hash('sha256', (string) json_encode(self::sortRecursive($input), JSON_THROW_ON_ERROR));
    }

    /**
     * Return cached schedules or compute and store them.
     *
     * @param  \Closure(): list<PrayerSchedule>  $compute
     * @return list<PrayerSchedule>
     */
    public function remember(string $key, \Closure $compute, bool $enabled, ?string $storeName, ?int $ttl): array
    {
        if (! $enabled) {
            return $compute();
        }

        try {
            /** @var Repository $store */
            $store = $this->cache->store($storeName);
            $cached = $store->get($key);
        } catch (\Throwable $exception) {
            $this->logger->warning('alfalaq timetable cache read failed', ['exception' => $exception]);

            return $compute();
        }

        if (is_array($cached) && self::isValidRows($cached)) {
            /** @var list<PrayerSchedule> $cached */
            return $cached;
        }

        $computed = $compute();

        try {
            if ($ttl === null) {
                $store->forever($key, $computed);
            } else {
                $store->put($key, $computed, $ttl);
            }
        } catch (\Throwable $exception) {
            $this->logger->warning('alfalaq timetable cache write failed', ['exception' => $exception]);
        }

        return $computed;
    }

    /**
     * Whether this exact instance came from the calculator-free binding the package registered.
     *
     * Identity, not a re-resolution of the binding, is checked: bind(), instance(),
     * extend() and contextual overrides all supply a different instance.
     */
    public function usesDefaultCalculator(TimetableService $candidate): bool
    {
        return $this->defaultMarker->knows($candidate);
    }

    /** @param  array<mixed>  $value */
    private static function isValidRows(array $value): bool
    {
        if (! array_is_list($value) || $value === []) {
            return false;
        }

        return count($value) === count(array_filter(
            $value,
            static fn (mixed $row): bool => $row instanceof PrayerSchedule,
        ));
    }

    /**
     * @param  array<mixed>  $value
     * @return array<mixed>
     */
    private static function sortRecursive(array $value): array
    {
        ksort($value);

        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = self::sortRecursive($item);
            }
        }

        return $value;
    }
}
