<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Caching;

use AlFalaq\AlFalaq\Prayer\Enums\CalculationMethod;
use AlFalaq\AlFalaq\Prayer\Services\TimetableService;
use AlFalaq\AlFalaq\Prayer\ValueObjects\CalculationParameters;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerSchedule;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\LibraryVersion;
use Illuminate\Contracts\Cache\Factory;
use Illuminate\Contracts\Cache\Repository;
use Psr\Log\LoggerInterface;

/** Opt-in, version-complete cache for compact monthly timetables. */
final readonly class TimetableCache
{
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
            // Base64 keeps arbitrary discriminator bytes losslessly UTF-8-safe for JSON.
            'discriminator' => $discriminator === null ? null : base64_encode($discriminator),
        ];

        return $prefix.hash('sha256', (string) json_encode(self::sortRecursive($input), JSON_THROW_ON_ERROR));
    }

    /**
     * Return cached schedules or compute and store them.
     *
     * @param  \Closure(): list<PrayerSchedule>  $compute
     * @return list<PrayerSchedule>
     */
    public function remember(
        string $key,
        \Closure $compute,
        bool $enabled,
        ?string $storeName,
        ?int $ttl,
        ?int $expectedYear = null,
        ?int $expectedMonth = null,
        bool $allowOutOfMonthRows = false,
    ): array {
        if (! $enabled) {
            return $compute();
        }

        try {
            /** @var Repository $store */
            $store = $this->cache->store($storeName);
            $cached = $store->get($key);
        } catch (\Throwable $exception) {
            $this->logWarning('alfalaq timetable cache read failed', $exception);

            return $compute();
        }

        if (is_array($cached) && self::isValidRows($cached)
            && ($expectedYear === null || $expectedMonth === null || self::isValidForMonth($cached, $expectedYear, $expectedMonth, $allowOutOfMonthRows))) {
            /** @var list<PrayerSchedule> $cached */
            return $cached;
        }

        $computed = $compute();

        try {
            $written = $ttl === null
                ? $store->forever($key, $computed)
                : $store->put($key, $computed, $ttl);

            if ($written === false) {
                $this->logWarning('alfalaq timetable cache write failed', new \RuntimeException('Cache store reported a failed write.'));
            }
        } catch (\Throwable $exception) {
            $this->logWarning('alfalaq timetable cache write failed', $exception);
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
     * Whether rows are the requested month's days in ascending order.
     *
     * The middle row is checked because the first/last UTC instants may fall in
     * an adjacent month at extreme longitudes; the middle civil day cannot.
     * Under NEAREST_DAY even that check is unsafe: unsolvable dates map to the
     * nearest solvable date, so duplicates and adjacent-month rows are legal.
     *
     * @param  array<array-key, mixed>  $rows
     */
    private static function isValidForMonth(array $rows, int $year, int $month, bool $allowOutOfMonthRows = false): bool
    {
        $days = (int) CivilDate::fromYmd($year, $month, 1)->toUtcMidnight()->format('t');

        if (count($rows) !== $days) {
            return false;
        }

        $previous = null;

        foreach ($rows as $index => $row) {
            if (! $row instanceof PrayerSchedule) {
                return false;
            }

            $timestamp = $row->fajr->getTimestamp();

            // NEAREST_DAY maps consecutive unsolvable dates to one solvable date,
            // so equal adjacent timestamps are legal output under that rule only.
            if ($previous !== null && ($allowOutOfMonthRows ? $timestamp < $previous : $timestamp <= $previous)) {
                return false;
            }

            if (! $allowOutOfMonthRows
                && $index === intdiv($days, 2)
                && $row->fajr->format('Y-m') !== sprintf('%04d-%02d', $year, $month)) {
                return false;
            }

            $previous = $timestamp;
        }

        return true;
    }

    /** Log a cache failure without letting a broken logger replace the result. */
    private function logWarning(string $message, \Throwable $exception): void
    {
        try {
            $this->logger->warning($message, ['exception' => $exception]);
        } catch (\Throwable) {
            // A logging failure must not replace the computed result.
        }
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
