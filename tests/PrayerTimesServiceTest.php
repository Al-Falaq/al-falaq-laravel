<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\AlFalaq\Prayer\Enums\Prayer;
use AlFalaq\AlFalaq\Prayer\Services\NextPrayerResolver;
use AlFalaq\AlFalaq\Prayer\Services\PrayerTimesCalculator;
use AlFalaq\AlFalaq\Prayer\Services\SunnahCalculator;
use AlFalaq\AlFalaq\Prayer\Services\TimetableService;
use AlFalaq\AlFalaq\Prayer\ValueObjects\NextPrayer;
use AlFalaq\AlFalaq\Prayer\ValueObjects\SunnahTimes;
use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Laravel\Caching\DefaultTimetableMarker;
use AlFalaq\Laravel\Caching\TimetableCache;
use AlFalaq\Laravel\Factories\CalculationParametersFactory;
use AlFalaq\Laravel\Services\PrayerTimesService;
use AlFalaq\Laravel\Tests\Doubles\RecordingCacheFactory;
use AlFalaq\Laravel\Tests\Doubles\RecordingCacheRepository;
use AlFalaq\Laravel\Tests\Doubles\RecordingLogger;
use Illuminate\Contracts\Cache\Factory;
use Illuminate\Support\Facades\Date;

final class PrayerTimesServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        Date::setTestNow();
        parent::tearDown();
    }

    public function test_uses_configured_coordinates_date_and_parameters(): void
    {
        $service = $this->app->make(PrayerTimesService::class);
        $date = CivilDate::fromYmd(2025, 3, 1);

        $actual = $service->prayerTimes(date: $date)->toArray();
        $expected = PrayerTimesCalculator::defaultFor(
            $this->app->make(CalculationParametersFactory::class)->from(),
        )->calculate(Coordinates::fromDegrees(3.1390, 101.6869), $date,
            $this->app->make(CalculationParametersFactory::class)->from(),
        )->toArray();

        self::assertSame($expected, $actual);
    }

    public function test_per_call_parameters_select_the_calculator_strategy(): void
    {
        $service = $this->app->make(PrayerTimesService::class);
        $date = CivilDate::fromYmd(2025, 6, 15);
        $coordinates = Coordinates::fromDegrees(60.0, 17.0);

        $configured = $service->prayerTimes($coordinates, $date);
        $overridden = $service->prayerTimes(
            $coordinates,
            $date,
            ['high_latitude_rule' => 'seventh_of_night'],
        );

        $expected = PrayerTimesCalculator::defaultFor(
            $this->app->make(CalculationParametersFactory::class)->from([
                'high_latitude_rule' => 'seventh_of_night',
            ]),
        )->calculate(
            $coordinates,
            $date,
            $this->app->make(CalculationParametersFactory::class)->from([
                'high_latitude_rule' => 'seventh_of_night',
            ]),
        )->timeFor(Prayer::FAJR)->format('H:i:s');

        self::assertNotSame(
            $configured->timeFor(Prayer::FAJR)->format('H:i:s'),
            $overridden->timeFor(Prayer::FAJR)->format('H:i:s'),
        );
        self::assertSame($expected, $overridden->timeFor(Prayer::FAJR)->format('H:i:s'));
    }

    public function test_explicit_coordinates_ignore_invalid_configured_coordinates(): void
    {
        $this->app['config']->set('alfalaq.coordinates', 'not-a-pair');
        $coordinates = Coordinates::fromDegrees(3.1390, 101.6869);
        $date = CivilDate::fromYmd(2025, 3, 1);
        $parameters = $this->app->make(CalculationParametersFactory::class)->from();

        self::assertSame(
            PrayerTimesCalculator::defaultFor($parameters)
                ->calculate($coordinates, $date, $parameters)->toArray(),
            $this->app->make(PrayerTimesService::class)
                ->prayerTimes($coordinates, $date, $parameters)->toArray(),
        );
    }

    public function test_metadata_sibling_returns_the_core_outcome(): void
    {
        $service = $this->app->make(PrayerTimesService::class);
        $date = CivilDate::fromYmd(2025, 3, 1);
        $parameters = $this->app->make(CalculationParametersFactory::class)->from();
        $coordinates = Coordinates::fromDegrees(3.1390, 101.6869);

        self::assertSame(
            PrayerTimesCalculator::defaultFor($parameters)
                ->calculateWithMetadata($coordinates, $date, $parameters)->toArray(),
            $service->prayerTimesWithMetadata(date: $date)->toArray(),
        );
    }

    public function test_missing_coordinates_are_rejected(): void
    {
        $this->app['config']->set('alfalaq.coordinates', null);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('coordinates');

        $this->app->make(PrayerTimesService::class)->prayerTimes(date: CivilDate::fromYmd(2025, 3, 1));
    }

    public function test_timetable_matches_direct_core_call(): void
    {
        $service = $this->app->make(PrayerTimesService::class);
        $coordinates = Coordinates::fromDegrees(3.1390, 101.6869);
        $parameters = $this->app->make(CalculationParametersFactory::class)->from(['method' => 'jakim']);

        $expected = TimetableService::default()->monthly($coordinates, 2025, 3, $parameters);
        $actual = $service->timetable(2025, 3, $coordinates, $parameters, 'regression-key');

        self::assertCount(31, $actual);
        self::assertSame(
            array_map(static fn ($row): array => $row->toArray(), $expected),
            array_map(static fn ($row): array => $row->toArray(), $actual),
        );
    }

    public function test_timetable_metadata_matches_direct_core_call(): void
    {
        $service = $this->app->make(PrayerTimesService::class);
        $coordinates = Coordinates::fromDegrees(3.1390, 101.6869);
        $parameters = $this->app->make(CalculationParametersFactory::class)->from(['method' => 'jakim']);

        $expected = TimetableService::default()->monthlyWithMetadata($coordinates, 2025, 3, $parameters);
        $actual = $service->timetableWithMetadata(2025, 3, $coordinates, $parameters);

        self::assertCount(31, $actual);
        self::assertSame(
            array_map(static fn ($row): array => $row->toArray(), $expected),
            array_map(static fn ($row): array => $row->toArray(), $actual),
        );
    }

    public function test_invalid_month_propagates_the_core_exception(): void
    {
        $this->expectException(ValidationException::class);

        $this->app->make(PrayerTimesService::class)->timetable(2025, 13);
    }

    public function test_per_call_parameters_change_the_timetable(): void
    {
        $service = $this->app->make(PrayerTimesService::class);
        $coordinates = Coordinates::fromDegrees(60.0, 17.0);

        $default = $service->timetable(2025, 6, $coordinates)[14]->timeFor(Prayer::FAJR)->format('H:i:s');
        $overridden = $service->timetable(2025, 6, $coordinates, ['high_latitude_rule' => 'seventh_of_night'])[14]
            ->timeFor(Prayer::FAJR)
            ->format('H:i:s');

        self::assertNotSame($default, $overridden);
    }

    public function test_next_prayer_uses_the_edge_clock_when_now_is_omitted(): void
    {
        Date::setTestNow('2025-03-01 10:00:00');

        $service = $this->app->make(PrayerTimesService::class);
        $today = $service->prayerTimes(date: CivilDate::fromYmd(2025, 3, 1));
        $tomorrow = $service->prayerTimes(date: CivilDate::fromYmd(2025, 3, 2));
        $expected = NextPrayerResolver::default()->resolve(
            $today,
            $tomorrow,
            new \DateTimeImmutable('2025-03-01 10:00:00', new \DateTimeZone('UTC')),
        );
        $actual = $service->nextPrayer($today, $tomorrow);

        self::assertInstanceOf(NextPrayer::class, $actual);
        self::assertEquals($expected, $actual);
        self::assertSame($expected->prayer, $actual->prayer);
        self::assertSame($expected->at->format(DATE_ATOM), $actual->at->format(DATE_ATOM));
        self::assertSame($expected->inSeconds, $actual->inSeconds);
    }

    public function test_next_prayer_converts_an_explicit_non_utc_now(): void
    {
        $service = $this->app->make(PrayerTimesService::class);
        $today = $service->prayerTimes(date: CivilDate::fromYmd(2025, 3, 1));
        $tomorrow = $service->prayerTimes(date: CivilDate::fromYmd(2025, 3, 2));
        $local = new \DateTimeImmutable('2025-03-01 11:00:00', new \DateTimeZone('Asia/Kuala_Lumpur'));
        $expected = NextPrayerResolver::default()->resolve(
            $today,
            $tomorrow,
            new \DateTimeImmutable('2025-03-01 03:00:00', new \DateTimeZone('UTC')),
        );

        self::assertEquals($expected, $service->nextPrayer($today, $tomorrow, $local));
    }

    public function test_sunnah_matches_direct_core_call(): void
    {
        $service = $this->app->make(PrayerTimesService::class);
        $coordinates = Coordinates::fromDegrees(3.1390, 101.6869);
        $date = CivilDate::fromYmd(2025, 3, 1);
        $parameters = $this->app->make(CalculationParametersFactory::class)->from(['method' => 'jakim']);
        $expected = SunnahCalculator::fromCalculator(
            PrayerTimesCalculator::defaultFor($parameters),
            $coordinates,
            $date,
            $parameters,
        )->calculate();
        $actual = $service->sunnah($coordinates, $date, $parameters);

        self::assertInstanceOf(SunnahTimes::class, $actual);
        self::assertEquals($expected, $actual);
        foreach (['middleOfNight', 'firstThird', 'lastThird', 'fajr', 'maghrib'] as $field) {
            self::assertSame($expected->{$field}->format(DATE_ATOM), $actual->{$field}->format(DATE_ATOM));
        }
    }

    /** @return array{PrayerTimesService, RecordingCacheFactory, RecordingCacheRepository} */
    private function timetableServiceWithRecordingCache(bool $enabled, string $binding = 'default', ?int $ttl = null): array
    {
        $this->app['config']->set('alfalaq.cache', [
            'enabled' => $enabled,
            'store' => null,
            'ttl' => $ttl,
            'prefix' => 'alfalaq:',
        ]);

        if ($binding === 'bind') {
            $this->app->bind(TimetableService::class, static fn (): TimetableService => TimetableService::default());
        } elseif ($binding === 'instance') {
            $this->app->instance(TimetableService::class, TimetableService::default());
        } elseif ($binding === 'extend') {
            $this->app->extend(
                TimetableService::class,
                static fn (TimetableService $service): TimetableService => new TimetableService(PrayerTimesCalculator::default()),
            );
        } elseif ($binding === 'contextual') {
            $this->app->when(PrayerTimesService::class)
                ->needs(TimetableService::class)
                ->give(static fn (): TimetableService => new TimetableService(PrayerTimesCalculator::default()));
        }

        $repository = new RecordingCacheRepository;
        $factory = new RecordingCacheFactory($repository);
        $this->app->instance(Factory::class, $factory);

        return [$this->app->make(PrayerTimesService::class), $factory, $repository];
    }

    public function test_enabled_cache_is_used_with_the_default_binding_without_discriminator(): void
    {
        [$service, $factory, $repository] = $this->timetableServiceWithRecordingCache(true);
        $rows = $service->timetable(2025, 2);

        self::assertCount(28, $rows);
        self::assertSame(1, $factory->storeCalls);
        self::assertSame(['get', 'forever'], $repository->calls);
    }

    public function test_enabled_cache_is_used_with_the_default_binding_with_discriminator(): void
    {
        [$service, $factory] = $this->timetableServiceWithRecordingCache(true);
        $rows = $service->timetable(2025, 2, cacheDiscriminator: 'host-calculator');

        self::assertCount(28, $rows);
        self::assertSame(1, $factory->storeCalls);
    }

    public function test_enabled_cache_is_bypassed_for_bound_custom_timetable_without_discriminator(): void
    {
        [$service, $factory, $repository] = $this->timetableServiceWithRecordingCache(true, 'bind');
        $rows = $service->timetable(2025, 2);

        self::assertCount(28, $rows);
        self::assertSame(0, $factory->storeCalls);
        self::assertSame([], $repository->calls);
    }

    public function test_enabled_cache_is_bypassed_for_instance_custom_timetable_without_discriminator(): void
    {
        [$service, $factory, $repository] = $this->timetableServiceWithRecordingCache(true, 'instance');
        $rows = $service->timetable(2025, 2);

        self::assertCount(28, $rows);
        self::assertSame(0, $factory->storeCalls);
        self::assertSame([], $repository->calls);
    }

    public function test_enabled_cache_is_used_for_custom_timetable_with_discriminator(): void
    {
        [$service, $factory, $repository] = $this->timetableServiceWithRecordingCache(true, 'bind');
        $rows = $service->timetable(2025, 2, cacheDiscriminator: 'host-calculator');

        self::assertCount(28, $rows);
        self::assertSame(1, $factory->storeCalls);

        $cache = $this->app->make(TimetableCache::class);
        $coordinates = Coordinates::fromDegrees(3.1390, 101.6869);
        $parameters = $this->app->make(CalculationParametersFactory::class)->from();
        $expectedKey = $cache->key($coordinates, 2025, 2, $parameters, 'host-calculator', 'alfalaq:');
        $defaultKey = $cache->key($coordinates, 2025, 2, $parameters, null, 'alfalaq:');

        self::assertContains($expectedKey, $repository->keys);
        self::assertNotContains($defaultKey, $repository->keys);
    }

    public function test_disabled_cache_is_never_used_with_default_binding(): void
    {
        [$service, $factory] = $this->timetableServiceWithRecordingCache(false);
        $rows = $service->timetable(2025, 2);

        self::assertCount(28, $rows);
        self::assertSame(0, $factory->storeCalls);
    }

    public function test_disabled_cache_is_never_used_with_custom_binding_and_discriminator(): void
    {
        [$service, $factory] = $this->timetableServiceWithRecordingCache(false, 'bind');
        $rows = $service->timetable(2025, 2, cacheDiscriminator: 'host-calculator');

        self::assertCount(28, $rows);
        self::assertSame(0, $factory->storeCalls);
    }

    public function test_enabled_cache_is_bypassed_for_extended_timetable_without_discriminator(): void
    {
        [$service, $factory, $repository] = $this->timetableServiceWithRecordingCache(true, 'extend');
        $rows = $service->timetable(2025, 2);

        self::assertCount(28, $rows);
        self::assertSame(0, $factory->storeCalls);
        self::assertSame([], $repository->calls);
    }

    public function test_enabled_cache_is_bypassed_for_contextual_timetable_without_discriminator(): void
    {
        [$service, $factory, $repository] = $this->timetableServiceWithRecordingCache(true, 'contextual');
        $rows = $service->timetable(2025, 2);

        self::assertCount(28, $rows);
        self::assertSame(0, $factory->storeCalls);
        self::assertSame([], $repository->calls);
    }

    public function test_timetable_metadata_never_touches_the_cache(): void
    {
        [$service, $factory, $repository] = $this->timetableServiceWithRecordingCache(true);
        $rows = $service->timetableWithMetadata(2025, 2);

        self::assertCount(28, $rows);
        self::assertSame(0, $factory->storeCalls);
        self::assertSame([], $repository->calls);
    }

    public function test_wrong_month_cache_entry_is_discarded_by_the_service(): void
    {
        [$service, $factory, $repository] = $this->timetableServiceWithRecordingCache(true);
        $coordinates = Coordinates::fromDegrees(3.1390, 101.6869);
        $parameters = $this->app->make(CalculationParametersFactory::class)->from();
        $cache = $this->app->make(TimetableCache::class);
        $februaryKey = $cache->key($coordinates, 2025, 2, $parameters, null, 'alfalaq:');
        $marchRows = TimetableService::default()->monthly($coordinates, 2025, 3, $parameters);

        $repository->forever($februaryKey, $marchRows);
        $repository->keys = [];

        $rows = $service->timetable(2025, 2);
        $expected = TimetableService::default()->monthly($coordinates, 2025, 2, $parameters);

        self::assertCount(28, $rows);
        self::assertSame(1, $factory->storeCalls);
        self::assertContains($februaryKey, $repository->keys);
        self::assertSame($expected[0]->toArray(), $rows[0]->toArray());
        self::assertSame($expected[27]->toArray(), $rows[27]->toArray());
    }

    public function test_same_count_wrong_middle_month_entry_is_discarded_without_polar_fallback(): void
    {
        [$service, $factory, $repository] = $this->timetableServiceWithRecordingCache(true);
        $coordinates = Coordinates::fromDegrees(3.1390, 101.6869);
        $parameters = $this->app->make(CalculationParametersFactory::class)->from();
        $cache = $this->app->make(TimetableCache::class);
        $februaryKey = $cache->key($coordinates, 2025, 2, $parameters, null, 'alfalaq:');
        $february = TimetableService::default()->monthly($coordinates, 2025, 2, $parameters);
        $march = TimetableService::default()->monthly($coordinates, 2025, 3, $parameters);
        $mixed = [...array_slice($february, 0, 14), ...array_slice($march, 1, 14)];

        $repository->forever($februaryKey, $mixed);
        $repository->keys = [];

        $rows = $service->timetable(2025, 2);

        self::assertCount(28, $rows);
        self::assertSame($february[14]->toArray(), $rows[14]->toArray());
        self::assertSame($february[27]->toArray(), $rows[27]->toArray());
    }

    public function test_invalid_utf8_discriminator_does_not_block_timetable_calculation(): void
    {
        [$service, $factory] = $this->timetableServiceWithRecordingCache(false);
        $rows = $service->timetable(2025, 2, cacheDiscriminator: "\xB1invalid");

        self::assertCount(28, $rows);
        self::assertSame(0, $factory->storeCalls);
    }

    public function test_enabled_cache_accepts_an_invalid_utf8_discriminator(): void
    {
        [$service, $factory] = $this->timetableServiceWithRecordingCache(true, 'bind');
        $rows = $service->timetable(2025, 2, cacheDiscriminator: "\xB1invalid");

        self::assertCount(28, $rows);
        self::assertSame(1, $factory->storeCalls);
    }

    public function test_configured_ttl_is_forwarded_by_the_service(): void
    {
        [$service, $factory, $repository] = $this->timetableServiceWithRecordingCache(true, 'default', 60);
        $rows = $service->timetable(2025, 2);

        self::assertCount(28, $rows);
        self::assertSame(1, $factory->storeCalls);
        self::assertSame([60], $repository->putTtls);
        self::assertNotContains('forever', $repository->calls);
    }

    public function test_key_serialisation_failure_still_returns_a_timetable(): void
    {
        $this->timetableServiceWithRecordingCache(true);
        $repository = new RecordingCacheRepository;
        $logger = new RecordingLogger;
        $this->app->instance(TimetableCache::class, new TimetableCache(
            new RecordingCacheFactory($repository),
            new DefaultTimetableMarker,
            $logger,
            "\xB1invalid",
        ));
        $this->app->forgetInstance(PrayerTimesService::class);
        $service = $this->app->make(PrayerTimesService::class);

        $rows = $service->timetable(2025, 2, cacheDiscriminator: 'x');

        self::assertCount(28, $rows);
        self::assertSame([], $repository->calls);
        self::assertContains('alfalaq timetable cache key serialisation failed', $logger->messages);
    }

    public function test_nearest_day_timetable_is_cached_at_high_latitudes(): void
    {
        [$service, $factory, $repository] = $this->timetableServiceWithRecordingCache(true);
        $coordinates = Coordinates::fromDegrees(69.6492, 18.9553);
        $parameters = ['polar_circle_rule' => 'nearest_day'];

        $first = $service->timetable(2025, 12, $coordinates, $parameters);
        $second = $service->timetable(2025, 12, $coordinates, $parameters);

        self::assertCount(31, $first);
        self::assertSame($first[0]->toArray(), $second[0]->toArray());
        self::assertSame($first[30]->toArray(), $second[30]->toArray());
        self::assertSame(['get', 'forever', 'get'], $repository->calls);
        self::assertSame(2, $factory->storeCalls);
    }
}
