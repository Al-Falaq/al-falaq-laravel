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
        self::assertSame('0.5.0', LibraryVersion::CURRENT);
        self::assertSame('method-defaults-v2', CalculationMethod::SOURCE_VERSION);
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

        // Pins every canonical input, including both calculation-version constants.
        self::assertSame(
            'alfalaq:f91a5d8f0137b0c53483b3bbb207cf7b414889883ec386366527ce21840a0d11',
            $cache->key($this->coordinates(), 2025, 3, $parameters, null, $this->prefix()),
        );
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
