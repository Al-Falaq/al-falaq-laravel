<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\AlFalaq\Moon\ValueObjects\CrescentVerdict;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerCalculationOutcome;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerSchedule;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Laravel\Caching\TimetableCache;
use AlFalaq\Laravel\Contracts\AlFalaqService;
use AlFalaq\Laravel\Factories\CalculationParametersFactory;
use AlFalaq\Laravel\Services\AlFalaqManager;
use AlFalaq\Laravel\Services\HijriService;
use AlFalaq\Laravel\Services\MoonService;
use AlFalaq\Laravel\Services\PrayerTimesService;
use AlFalaq\Laravel\Services\QiblaService;
use AlFalaq\Laravel\Tests\Doubles\RecordingCacheFactory;
use AlFalaq\Laravel\Tests\Doubles\RecordingCacheRepository;
use Illuminate\Contracts\Cache\Factory;

final class AlFalaqManagerTest extends TestCase
{
    public function test_resolves_the_manager_as_the_aggregate_contract(): void
    {
        self::assertInstanceOf(AlFalaqManager::class, $this->app->make(AlFalaqService::class));
    }

    public function test_delegates_prayer_times_and_qibla_to_focused_services(): void
    {
        $manager = $this->app->make(AlFalaqService::class);
        $date = CivilDate::fromYmd(2025, 3, 1);

        self::assertSame(
            $this->app->make(PrayerTimesService::class)
                ->prayerTimes(date: $date)->toArray(),
            $manager->prayerTimes(date: $date)->toArray(),
        );
        self::assertSame(
            $this->app->make(QiblaService::class)->qibla()->toArray(),
            $manager->qibla()->toArray(),
        );
    }

    public function test_delegates_parameters_to_the_factory(): void
    {
        $manager = $this->app->make(AlFalaqService::class);
        $overrides = ['madhab' => 'hanafi'];

        self::assertEquals(
            $this->app->make(CalculationParametersFactory::class)->from($overrides),
            $manager->parameters($overrides),
        );
        self::assertSame('hanafi', $manager->parameters($overrides)->toArray()['madhab']);
    }

    public function test_delegates_m3_operations_to_focused_services(): void
    {
        $manager = $this->app->make(AlFalaqService::class);
        $moon = $this->app->make(MoonService::class);
        $hijri = $this->app->make(HijriService::class);
        $coordinates = Coordinates::fromDegrees(3.1390, 101.6869);
        $date = CivilDate::fromYmd(2025, 3, 1);
        $instant = new \DateTimeImmutable('2025-03-01 12:00:00', new \DateTimeZone('Asia/Kuala_Lumpur'));

        self::assertSame(
            $moon->crescentGeometry($coordinates, $date)->toArray(),
            $manager->crescentGeometry($coordinates, $date)->toArray(),
        );
        self::assertSame(
            array_map(static fn (CrescentVerdict $verdict): array => $verdict->toArray(), $moon->crescentVerdicts($coordinates, $date)),
            array_map(static fn (CrescentVerdict $verdict): array => $verdict->toArray(), $manager->crescentVerdicts($coordinates, $date)),
        );
        self::assertSame(
            $moon->crescentGeometryWithMetadata($coordinates, $date)->toArray(),
            $manager->crescentGeometryWithMetadata($coordinates, $date)->toArray(),
        );
        self::assertSame(
            $moon->crescentEvaluationWithMetadata($coordinates, $date)->toArray(),
            $manager->crescentEvaluationWithMetadata($coordinates, $date)->toArray(),
        );
        self::assertSame(
            $hijri->hijri($instant, 'uqu')->toArray(),
            $manager->hijri($instant, 'uqu')->toArray(),
        );
        self::assertSame(
            $hijri->hijriWithMetadata($instant, 'uqu')->toArray(),
            $manager->hijriWithMetadata($instant, 'uqu')->toArray(),
        );
        self::assertSame('uqu', $manager->calendar('uqu')->name());
    }

    public function test_delegates_m2_operations_to_prayer_times_service(): void
    {
        $manager = $this->app->make(AlFalaqService::class);
        $service = $this->app->make(PrayerTimesService::class);
        $coordinates = Coordinates::fromDegrees(48.8566, 2.3522);
        $parameters = $this->app->make(CalculationParametersFactory::class)->from(['method' => 'egyptian', 'madhab' => 'hanafi']);
        $now = new \DateTimeImmutable('2025-03-01 10:00:00', new \DateTimeZone('UTC'));

        self::assertSame(
            array_map(static fn (PrayerSchedule $row): array => $row->toArray(), $service->timetable(2025, 3, $coordinates, $parameters, 'key')),
            array_map(static fn (PrayerSchedule $row): array => $row->toArray(), $manager->timetable(2025, 3, $coordinates, $parameters, 'key')),
        );
        self::assertSame(
            array_map(static fn (PrayerCalculationOutcome $row): array => $row->toArray(), $service->timetableWithMetadata(2025, 3, $coordinates, $parameters)),
            array_map(static fn (PrayerCalculationOutcome $row): array => $row->toArray(), $manager->timetableWithMetadata(2025, 3, $coordinates, $parameters)),
        );

        $today = $service->prayerTimes(date: CivilDate::fromYmd(2025, 3, 1));
        $tomorrow = $service->prayerTimes(date: CivilDate::fromYmd(2025, 3, 2));
        self::assertEquals(
            $service->nextPrayer($today, $tomorrow, $now),
            $manager->nextPrayer($today, $tomorrow, $now),
        );
        self::assertEquals(
            $service->sunnah($coordinates, CivilDate::fromYmd(2025, 3, 1), $parameters),
            $manager->sunnah($coordinates, CivilDate::fromYmd(2025, 3, 1), $parameters),
        );
    }

    public function test_manager_forwards_the_cache_discriminator(): void
    {
        $this->app['config']->set('alfalaq.cache', [
            'enabled' => true,
            'store' => null,
            'ttl' => null,
            'prefix' => 'alfalaq:',
        ]);
        $repository = new RecordingCacheRepository;
        $this->app->instance(Factory::class, new RecordingCacheFactory($repository));
        $coordinates = Coordinates::fromDegrees(48.8566, 2.3522);
        $parameters = $this->app->make(CalculationParametersFactory::class)->from(['method' => 'egyptian']);

        $rows = $this->app->make(AlFalaqService::class)
            ->timetable(2025, 2, $coordinates, $parameters, 'manager-key');

        self::assertCount(28, $rows);
        $cache = $this->app->make(TimetableCache::class);
        $expectedKey = $cache->key($coordinates, 2025, 2, $parameters, 'manager-key', 'alfalaq:');
        $defaultKey = $cache->key($coordinates, 2025, 2, $parameters, null, 'alfalaq:');
        self::assertContains($expectedKey, $repository->keys);
        self::assertNotContains($defaultKey, $repository->keys);
    }
}
