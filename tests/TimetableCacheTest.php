<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\AlFalaq\Prayer\Enums\CalculationMethod;
use AlFalaq\AlFalaq\Prayer\Services\PrayerTimesCalculator;
use AlFalaq\AlFalaq\Prayer\Services\TimetableService;
use AlFalaq\AlFalaq\Prayer\ValueObjects\CalculationParameters;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerSchedule;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\LibraryVersion;
use AlFalaq\Laravel\Caching\DefaultTimetableMarker;
use AlFalaq\Laravel\Caching\TimetableCache;
use AlFalaq\Laravel\Factories\CalculationParametersFactory;
use AlFalaq\Laravel\Tests\Doubles\RecordingCacheFactory;
use AlFalaq\Laravel\Tests\Doubles\RecordingCacheRepository;
use AlFalaq\Laravel\Tests\Doubles\RecordingLogger;
use Composer\InstalledVersions;

final class TimetableCacheTest extends TestCase
{
    private function coordinates(): Coordinates
    {
        return Coordinates::fromDegrees(3.1390, 101.6869);
    }

    /** @return non-empty-string */
    private function prefix(): string
    {
        return 'alfalaq:';
    }

    /** @return list<PrayerSchedule> */
    private function rows(): array
    {
        $parameters = $this->app->make(CalculationParametersFactory::class)->from();

        $calculator = PrayerTimesCalculator::defaultFor($parameters);

        return [
            $calculator->calculate($this->coordinates(), CivilDate::fromYmd(2025, 3, 1), $parameters),
            $calculator->calculate($this->coordinates(), CivilDate::fromYmd(2025, 3, 2), $parameters),
        ];
    }

    /** @return list<PrayerSchedule> */
    private function monthRows(int $year, int $month): array
    {
        $parameters = $this->app->make(CalculationParametersFactory::class)->from();
        $calculator = PrayerTimesCalculator::defaultFor($parameters);
        $days = (int) CivilDate::fromYmd($year, $month, 1)->toUtcMidnight()->format('t');
        $rows = [];

        for ($day = 1; $day <= $days; $day++) {
            $rows[] = $calculator->calculate($this->coordinates(), CivilDate::fromYmd($year, $month, $day), $parameters);
        }

        return $rows;
    }

    /** @return list<PrayerSchedule> */
    private function sequenceRows(string $start, int $count): array
    {
        $parameters = $this->app->make(CalculationParametersFactory::class)->from();
        $calculator = PrayerTimesCalculator::defaultFor($parameters);
        $startDate = new \DateTimeImmutable($start, new \DateTimeZone('UTC'));
        $rows = [];

        for ($day = 0; $day < $count; $day++) {
            $rows[] = $calculator->calculate(
                $this->coordinates(),
                CivilDate::fromDateTime($startDate->modify(sprintf('+%d days', $day))),
                $parameters,
            );
        }

        return $rows;
    }

    public function test_key_is_stable_for_identical_inputs(): void
    {
        $cache = $this->app->make(TimetableCache::class);
        $parameters = $this->app->make(CalculationParametersFactory::class)->from();

        $first = $cache->key($this->coordinates(), 2025, 3, $parameters, null, $this->prefix());
        $second = $cache->key($this->coordinates(), 2025, 3, $parameters, null, $this->prefix());

        self::assertSame($first, $second);
        self::assertStringStartsWith($this->prefix(), $first);
    }

    public function test_key_changes_with_every_version_complete_input(): void
    {
        $cache = $this->app->make(TimetableCache::class);
        $factory = $this->app->make(CalculationParametersFactory::class);
        $coordinates = $this->coordinates();
        $parameters = $factory->from();
        $key = static fn (Coordinates $c, int $y, int $m, CalculationParameters $p, ?string $d, string $prefix): string => $cache->key($c, $y, $m, $p, $d, $prefix);

        self::assertNotSame($key($coordinates, 2025, 3, $parameters, null, $this->prefix()), $key($coordinates, 2026, 3, $parameters, null, $this->prefix()));
        self::assertNotSame($key($coordinates, 2025, 3, $parameters, null, $this->prefix()), $key($coordinates, 2025, 4, $parameters, null, $this->prefix()));
        self::assertNotSame($key($coordinates, 2025, 3, $parameters, null, $this->prefix()), $key(Coordinates::fromDegrees(48.8566, 2.3522), 2025, 3, $parameters, null, $this->prefix()));
        self::assertNotSame($key($coordinates, 2025, 3, $parameters, null, $this->prefix()), $key($coordinates, 2025, 3, $factory->from(['madhab' => 'hanafi']), null, $this->prefix()));
        self::assertNotSame($key($coordinates, 2025, 3, $parameters, null, $this->prefix()), $key($coordinates, 2025, 3, $parameters, 'custom-calculator', $this->prefix()));
        self::assertNotSame($key($coordinates, 2025, 3, $parameters, null, $this->prefix()), $key($coordinates, 2025, 3, $parameters, null, 'other:'));

        $otherVersion = new TimetableCache(
            new RecordingCacheFactory(new RecordingCacheRepository),
            new DefaultTimetableMarker,
            new RecordingLogger,
            '9.9.9',
        );
        self::assertNotSame(
            $key($coordinates, 2025, 3, $parameters, null, $this->prefix()),
            $otherVersion->key($coordinates, 2025, 3, $parameters, null, $this->prefix()),
        );
        self::assertNotSame('', LibraryVersion::CURRENT);
        self::assertNotSame('', CalculationMethod::SOURCE_VERSION);
    }

    public function test_container_cache_key_uses_installed_package_version_and_reference(): void
    {
        $version = InstalledVersions::getPrettyVersion('al-falaq/laravel') ?? 'unknown';
        $reference = InstalledVersions::getReference('al-falaq/laravel');
        $manual = new TimetableCache(
            new RecordingCacheFactory(new RecordingCacheRepository),
            new DefaultTimetableMarker,
            new RecordingLogger,
            $reference === null ? $version : $version.'@'.$reference,
        );
        $parameters = $this->app->make(CalculationParametersFactory::class)->from();

        self::assertSame(
            $manual->key($this->coordinates(), 2025, 3, $parameters, null, $this->prefix()),
            $this->app->make(TimetableCache::class)->key($this->coordinates(), 2025, 3, $parameters, null, $this->prefix()),
        );
    }

    public function test_key_matches_the_pinned_golden_hash(): void
    {
        $cache = new TimetableCache(
            new RecordingCacheFactory(new RecordingCacheRepository),
            new DefaultTimetableMarker,
            new RecordingLogger,
            '1.0.0',
        );
        $parameters = $this->app->make(CalculationParametersFactory::class)->from();
        $coordinates = $this->coordinates();
        $input = [
            'coordinates' => $coordinates->toArray(),
            'year' => 2025,
            'month' => 3,
            'parameters' => $parameters->toArray(),
            'library_version' => LibraryVersion::CURRENT,
            'method_source_version' => CalculationMethod::SOURCE_VERSION,
            'package_version' => '1.0.0',
            'discriminator' => null,
        ];
        $sorted = (new \ReflectionMethod(TimetableCache::class, 'sortRecursive'))->invoke(null, $input);
        $expected = $this->prefix().hash('sha256', (string) json_encode($sorted, JSON_THROW_ON_ERROR));

        // Pins every canonical input, including both installed calculation-version constants.
        self::assertSame($expected, $cache->key($coordinates, 2025, 3, $parameters, null, $this->prefix()));
    }

    public function test_safe_key_logs_and_returns_null_on_serialisation_failure(): void
    {
        $logger = new RecordingLogger;
        $cache = new TimetableCache(
            new RecordingCacheFactory(new RecordingCacheRepository),
            new DefaultTimetableMarker,
            $logger,
            "\xB1invalid",
        );
        $parameters = $this->app->make(CalculationParametersFactory::class)->from();

        self::assertNull($cache->safeKey($this->coordinates(), 2025, 3, $parameters, null, $this->prefix()));
        self::assertContains('alfalaq timetable cache key serialisation failed', $logger->messages);
    }

    public function test_key_uses_sorted_parameters_regardless_of_override_order(): void
    {
        $factory = $this->app->make(CalculationParametersFactory::class);
        $cache = $this->app->make(TimetableCache::class);

        $first = $factory->from(['madhab' => 'hanafi', 'method' => 'egyptian']);
        $second = $factory->from(['method' => 'egyptian', 'madhab' => 'hanafi']);

        self::assertSame(
            $cache->key($this->coordinates(), 2025, 3, $first, null, $this->prefix()),
            $cache->key($this->coordinates(), 2025, 3, $second, null, $this->prefix()),
        );
    }

    public function test_remember_stores_on_miss_and_reads_on_hit(): void
    {
        $rows = $this->rows();
        $repository = new RecordingCacheRepository;
        $factory = new RecordingCacheFactory($repository);
        $cache = new TimetableCache($factory, new DefaultTimetableMarker, new RecordingLogger, '1.0.0');
        $computes = 0;
        $compute = function () use (&$computes, $rows): array {
            $computes++;

            return $rows;
        };

        $first = $cache->remember('test-key', $compute, true, null, null);
        self::assertCount(2, $first);
        self::assertSame($rows[0]->toArray(), $first[0]->toArray());
        self::assertSame($rows[1]->toArray(), $first[1]->toArray());
        self::assertContains('forever', $repository->calls);

        $second = $cache->remember('test-key', $compute, true, null, null);
        self::assertCount(2, $second);
        self::assertSame($first[0]->toArray(), $second[0]->toArray());
        self::assertSame($first[1]->toArray(), $second[1]->toArray());
        self::assertSame(1, $computes);
        self::assertSame(2, $factory->storeCalls);
    }

    public function test_disabled_cache_never_touches_the_store(): void
    {
        $factory = new RecordingCacheFactory(new RecordingCacheRepository);
        $cache = new TimetableCache($factory, new DefaultTimetableMarker, new RecordingLogger, '1.0.0');
        $rows = $this->rows();

        $result = $cache->remember('key', static fn (): array => $rows, false, null, null);

        self::assertCount(2, $result);
        self::assertSame($rows[0]->toArray(), $result[0]->toArray());
        self::assertSame($rows[1]->toArray(), $result[1]->toArray());
        self::assertSame(0, $factory->storeCalls);
    }

    public function test_malformed_cached_rows_are_discarded(): void
    {
        $repository = new RecordingCacheRepository;
        $repository->forever('key', ['not-a-schedule']);
        $cache = new TimetableCache(new RecordingCacheFactory($repository), new DefaultTimetableMarker, new RecordingLogger, '1.0.0');
        $rows = $this->rows();

        $result = $cache->remember('key', static fn (): array => $rows, true, null, null);

        self::assertCount(2, $result);
        self::assertSame($rows[0]->toArray(), $result[0]->toArray());
        self::assertSame($rows[1]->toArray(), $result[1]->toArray());
        self::assertContains('forever', $repository->calls);
    }

    public function test_store_failures_are_logged_and_calculation_proceeds(): void
    {
        $repository = new RecordingCacheRepository;
        $repository->failReads = true;
        $logger = new RecordingLogger;
        $cache = new TimetableCache(new RecordingCacheFactory($repository), new DefaultTimetableMarker, $logger, '1.0.0');
        $rows = $this->rows();

        $result = $cache->remember('key', static fn (): array => $rows, true, null, null);

        self::assertCount(2, $result);
        self::assertSame($rows[0]->toArray(), $result[0]->toArray());
        self::assertSame($rows[1]->toArray(), $result[1]->toArray());
        self::assertContains('warning', $logger->levels);
        self::assertSame('alfalaq timetable cache read failed', $logger->messages[0] ?? null);
        self::assertArrayHasKey('exception', $logger->contexts[0] ?? []);
    }

    public function test_write_failure_is_logged_and_result_still_returned(): void
    {
        $repository = new RecordingCacheRepository;
        $repository->failWrites = true;
        $logger = new RecordingLogger;
        $cache = new TimetableCache(new RecordingCacheFactory($repository), new DefaultTimetableMarker, $logger, '1.0.0');
        $rows = $this->rows();

        $result = $cache->remember('key', static fn (): array => $rows, true, null, null);

        self::assertCount(2, $result);
        self::assertSame($rows[0]->toArray(), $result[0]->toArray());
        self::assertSame($rows[1]->toArray(), $result[1]->toArray());
        self::assertContains('warning', $logger->levels);
        self::assertSame('alfalaq timetable cache write failed', $logger->messages[0] ?? null);
        self::assertArrayHasKey('exception', $logger->contexts[0] ?? []);
    }

    public function test_configured_ttl_is_forwarded_to_put(): void
    {
        $repository = new RecordingCacheRepository;
        $factory = new RecordingCacheFactory($repository);
        $cache = new TimetableCache($factory, new DefaultTimetableMarker, new RecordingLogger, '1.0.0');
        $rows = $this->rows();

        $result = $cache->remember('key', static fn (): array => $rows, true, 'redis', 60);

        self::assertCount(2, $result);
        self::assertSame($rows[0]->toArray(), $result[0]->toArray());
        self::assertSame($rows[1]->toArray(), $result[1]->toArray());
        self::assertContains('put', $repository->calls);
        self::assertSame([60], $repository->putTtls);
        self::assertNotContains('forever', $repository->calls);
    }

    public function test_invalid_utf8_discriminator_is_encoded_losslessly(): void
    {
        $cache = $this->app->make(TimetableCache::class);
        $parameters = $this->app->make(CalculationParametersFactory::class)->from();

        $first = $cache->key($this->coordinates(), 2025, 3, $parameters, "\xB1invalid", $this->prefix());
        $second = $cache->key($this->coordinates(), 2025, 3, $parameters, "\xB1invalid", $this->prefix());
        $other = $cache->key($this->coordinates(), 2025, 3, $parameters, "\xB2invalid", $this->prefix());

        self::assertSame($first, $second);
        self::assertNotSame($first, $other);
    }

    public function test_throwing_logger_cannot_replace_the_computed_result(): void
    {
        $readRepository = new RecordingCacheRepository;
        $readRepository->failReads = true;
        $readLogger = new RecordingLogger;
        $readLogger->failOnLog = true;
        $readCache = new TimetableCache(new RecordingCacheFactory($readRepository), new DefaultTimetableMarker, $readLogger, '1.0.0');
        $rows = $this->rows();

        $readResult = $readCache->remember('key', static fn (): array => $rows, true, null, null);
        self::assertCount(2, $readResult);

        $writeRepository = new RecordingCacheRepository;
        $writeRepository->failWrites = true;
        $writeLogger = new RecordingLogger;
        $writeLogger->failOnLog = true;
        $writeCache = new TimetableCache(new RecordingCacheFactory($writeRepository), new DefaultTimetableMarker, $writeLogger, '1.0.0');

        $writeResult = $writeCache->remember('key', static fn (): array => $rows, true, null, null);
        self::assertCount(2, $writeResult);
    }

    public function test_false_cache_writes_are_logged_and_result_still_returned(): void
    {
        foreach ([null, 60] as $ttl) {
            $repository = new RecordingCacheRepository;
            $repository->writeReturnsFalse = true;
            $logger = new RecordingLogger;
            $cache = new TimetableCache(new RecordingCacheFactory($repository), new DefaultTimetableMarker, $logger, '1.0.0');
            $rows = $this->rows();

            $result = $cache->remember('key', static fn (): array => $rows, true, null, $ttl);

            self::assertCount(2, $result);
            self::assertSame('alfalaq timetable cache write failed', $logger->messages[0] ?? null);
        }
    }

    public function test_rows_for_the_wrong_month_are_discarded(): void
    {
        $february = $this->monthRows(2025, 2);

        foreach ([$this->monthRows(2025, 3), array_reverse($february), array_slice($this->monthRows(2025, 3), 0, 28)] as $wrong) {
            $repository = new RecordingCacheRepository;
            $repository->forever('key', $wrong);
            $cache = new TimetableCache(new RecordingCacheFactory($repository), new DefaultTimetableMarker, new RecordingLogger, '1.0.0');

            $result = $cache->remember('key', static fn (): array => $february, true, null, null, 2025, 2);

            self::assertCount(28, $result);
            self::assertSame($february[0]->toArray(), $result[0]->toArray());
            self::assertSame($february[27]->toArray(), $result[27]->toArray());
        }
    }

    public function test_shifted_day_sequence_is_discarded(): void
    {
        $february = $this->monthRows(2025, 2);
        $shifted = $this->sequenceRows('2025-01-20', 28);
        $repository = new RecordingCacheRepository;
        $repository->forever('key', $shifted);
        $cache = new TimetableCache(new RecordingCacheFactory($repository), new DefaultTimetableMarker, new RecordingLogger, '1.0.0');

        $result = $cache->remember('key', static fn (): array => $february, true, null, null, 2025, 2);

        self::assertCount(28, $result);
        self::assertSame($february[0]->toArray(), $result[0]->toArray());
        self::assertSame($february[27]->toArray(), $result[27]->toArray());
    }

    public function test_previous_day_utc_dhuhr_rows_are_a_cache_hit(): void
    {
        $parameters = $this->app->make(CalculationParametersFactory::class)->from([
            'method' => 'muslim_world_league',
            'adjustments' => ['dhuhr' => -60],
        ]);
        $coordinates = Coordinates::fromDegrees(0, 179);
        $rows = TimetableService::default()->monthly($coordinates, 2025, 2, $parameters);

        self::assertSame('2025-01-31', $rows[0]->dhuhr->format('Y-m-d'));

        $repository = new RecordingCacheRepository;
        $repository->forever('key', $rows);
        $cache = new TimetableCache(new RecordingCacheFactory($repository), new DefaultTimetableMarker, new RecordingLogger, '1.0.0');
        $computes = 0;
        $compute = function () use (&$computes): array {
            $computes++;

            return [];
        };

        $result = $cache->remember('key', $compute, true, null, null, 2025, 2);

        self::assertSame(0, $computes);
        self::assertCount(28, $result);
        self::assertSame($rows[0]->toArray(), $result[0]->toArray());
    }

    public function test_correct_month_rows_are_a_cache_hit(): void
    {
        $february = $this->monthRows(2025, 2);
        $repository = new RecordingCacheRepository;
        $repository->forever('key', $february);
        $cache = new TimetableCache(new RecordingCacheFactory($repository), new DefaultTimetableMarker, new RecordingLogger, '1.0.0');
        $computes = 0;
        $compute = function () use (&$computes): array {
            $computes++;

            return [];
        };

        $result = $cache->remember('key', $compute, true, null, null, 2025, 2);

        self::assertSame(0, $computes);
        self::assertCount(28, $result);
        self::assertSame($february[0]->toArray(), $result[0]->toArray());
        self::assertSame($february[27]->toArray(), $result[27]->toArray());
    }

    public function test_duplicate_timestamps_are_discarded_without_polar_fallback(): void
    {
        $february = $this->monthRows(2025, 2);
        $wrong = $february;
        $wrong[1] = $wrong[0];
        $repository = new RecordingCacheRepository;
        $repository->forever('key', $wrong);
        $cache = new TimetableCache(new RecordingCacheFactory($repository), new DefaultTimetableMarker, new RecordingLogger, '1.0.0');

        $result = $cache->remember('key', static fn (): array => $february, true, null, null, 2025, 2);

        self::assertSame($february[1]->toArray(), $result[1]->toArray());
    }

    public function test_middle_row_month_is_checked(): void
    {
        $february = $this->monthRows(2025, 2);
        $march = $this->monthRows(2025, 3);
        // 28 ascending rows whose middle row falls in March: only the middle-row check rejects them.
        $wrong = [...array_slice($february, 0, 14), ...array_slice($march, 1, 14)];
        $repository = new RecordingCacheRepository;
        $repository->forever('key', $wrong);
        $cache = new TimetableCache(new RecordingCacheFactory($repository), new DefaultTimetableMarker, new RecordingLogger, '1.0.0');

        $result = $cache->remember('key', static fn (): array => $february, true, null, null, 2025, 2);

        self::assertSame($february[14]->toArray(), $result[14]->toArray());
    }

    public function test_partial_month_expectation_skips_month_validation(): void
    {
        $rows = $this->rows();

        foreach ([[2025, null], [null, 2]] as [$year, $month]) {
            $repository = new RecordingCacheRepository;
            $repository->forever('key', $rows);
            $cache = new TimetableCache(new RecordingCacheFactory($repository), new DefaultTimetableMarker, new RecordingLogger, '1.0.0');
            $computes = 0;
            $compute = function () use (&$computes, $rows): array {
                $computes++;

                return $rows;
            };

            $result = $cache->remember('key', $compute, true, null, null, $year, $month);

            self::assertCount(2, $result);
            self::assertSame(0, $computes);
        }
    }

    /** @return list<PrayerSchedule> */
    private function polarDecemberRows(): array
    {
        $parameters = $this->app->make(CalculationParametersFactory::class)->from(['polar_circle_rule' => 'nearest_day']);

        return TimetableService::default()->monthly(
            Coordinates::fromDegrees(69.6492, 18.9553),
            2025,
            12,
            $parameters,
        );
    }

    public function test_polar_nearest_day_rows_are_a_cache_hit_when_allowed(): void
    {
        $polar = $this->polarDecemberRows();
        $repository = new RecordingCacheRepository;
        $repository->forever('key', $polar);
        $cache = new TimetableCache(new RecordingCacheFactory($repository), new DefaultTimetableMarker, new RecordingLogger, '1.0.0');
        $computes = 0;
        $compute = function () use (&$computes): array {
            $computes++;

            return [];
        };

        $result = $cache->remember('key', $compute, true, null, null, 2025, 12, true);

        self::assertSame(0, $computes);
        self::assertCount(31, $result);
        self::assertSame($polar[0]->toArray(), $result[0]->toArray());
    }

    public function test_polar_nearest_day_rows_are_discarded_without_the_fallback(): void
    {
        $polar = $this->polarDecemberRows();
        $repository = new RecordingCacheRepository;
        $repository->forever('key', $polar);
        $cache = new TimetableCache(new RecordingCacheFactory($repository), new DefaultTimetableMarker, new RecordingLogger, '1.0.0');
        $sentinel = $this->rows();

        $result = $cache->remember('key', static fn (): array => $sentinel, true, null, null, 2025, 12);

        self::assertCount(2, $result);
        self::assertSame($sentinel[0]->toArray(), $result[0]->toArray());
    }

    public function test_decreasing_polar_rows_are_discarded_even_when_allowed(): void
    {
        $repository = new RecordingCacheRepository;
        $repository->forever('key', array_reverse($this->polarDecemberRows()));
        $cache = new TimetableCache(new RecordingCacheFactory($repository), new DefaultTimetableMarker, new RecordingLogger, '1.0.0');
        $sentinel = $this->rows();

        $result = $cache->remember('key', static fn (): array => $sentinel, true, null, null, 2025, 12, true);

        self::assertCount(2, $result);
        self::assertSame($sentinel[0]->toArray(), $result[0]->toArray());
    }

    public function test_associative_cached_value_is_discarded(): void
    {
        $rows = $this->rows();
        $repository = new RecordingCacheRepository;
        $repository->forever('key', ['first' => $rows[0]]);
        $cache = new TimetableCache(new RecordingCacheFactory($repository), new DefaultTimetableMarker, new RecordingLogger, '1.0.0');

        $result = $cache->remember('key', static fn (): array => $rows, true, null, null);

        self::assertCount(2, $result);
    }

    public function test_canonicalisation_sorts_nested_keys_recursively(): void
    {
        $method = new \ReflectionMethod(TimetableCache::class, 'sortRecursive');
        $sorted = $method->invoke(null, ['b' => ['z' => 1, 'a' => 2], 'a' => 3]);

        self::assertSame(['a' => 3, 'b' => ['a' => 2, 'z' => 1]], $sorted);
    }

    public function test_default_binding_is_detected_by_identity(): void
    {
        $cache = $this->app->make(TimetableCache::class);

        self::assertTrue($cache->usesDefaultCalculator($this->app->make(TimetableService::class)));
        self::assertFalse($cache->usesDefaultCalculator(TimetableService::default()));
        self::assertTrue($cache->usesDefaultCalculator($this->app->make(TimetableService::class)));
    }

    public function test_bound_instance_and_extended_overrides_are_detected(): void
    {
        $cache = $this->app->make(TimetableCache::class);

        $this->app->bind(TimetableService::class, static fn (): TimetableService => TimetableService::default());
        self::assertFalse($cache->usesDefaultCalculator($this->app->make(TimetableService::class)));

        $custom = new TimetableService(PrayerTimesCalculator::default());
        $this->app->instance(TimetableService::class, $custom);
        self::assertFalse($cache->usesDefaultCalculator($custom));

        $this->app->bind(
            TimetableService::class,
            static fn (): TimetableService => TimetableService::default(),
        );
        $this->app->extend(
            TimetableService::class,
            static fn (TimetableService $service): TimetableService => new TimetableService(PrayerTimesCalculator::default()),
        );
        self::assertFalse($cache->usesDefaultCalculator($this->app->make(TimetableService::class)));
    }
}
