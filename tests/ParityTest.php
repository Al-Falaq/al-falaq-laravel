<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\AlFalaq\Hijri\Enums\MabimsCountry;
use AlFalaq\AlFalaq\Hijri\Services\GregorianToHijriConverter;
use AlFalaq\AlFalaq\Hijri\Strategies\MabimsCalendar;
use AlFalaq\AlFalaq\Hijri\Strategies\TabularCalendar;
use AlFalaq\AlFalaq\Hijri\Strategies\UmmAlQuraCalendar;
use AlFalaq\AlFalaq\Moon\Services\CrescentCalculator;
use AlFalaq\AlFalaq\Moon\ValueObjects\CrescentVerdict;
use AlFalaq\AlFalaq\Prayer\Services\NextPrayerResolver;
use AlFalaq\AlFalaq\Prayer\Services\PrayerTimesCalculator;
use AlFalaq\AlFalaq\Prayer\Services\SunnahCalculator;
use AlFalaq\AlFalaq\Prayer\Services\TimetableService;
use AlFalaq\AlFalaq\Prayer\ValueObjects\NextPrayer;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerCalculationOutcome;
use AlFalaq\AlFalaq\Prayer\ValueObjects\PrayerSchedule;
use AlFalaq\AlFalaq\Prayer\ValueObjects\SunnahTimes;
use AlFalaq\AlFalaq\Qibla\Services\QiblaCalculator;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Laravel\Contracts\AlFalaqService;
use AlFalaq\Laravel\Factories\CalculationParametersFactory;
use AlFalaq\Laravel\Services\HijriService;
use AlFalaq\Laravel\Services\MoonService;
use AlFalaq\Laravel\Services\PrayerTimesService;
use AlFalaq\Laravel\Services\QiblaService;

final class ParityTest extends TestCase
{
    private function coordinates(): Coordinates
    {
        return Coordinates::fromDegrees(3.1390, 101.6869);
    }

    private function date(): CivilDate
    {
        return CivilDate::fromYmd(2025, 3, 1);
    }

    public function test_parameters_match_the_factory(): void
    {
        $overrides = ['method' => 'egyptian', 'madhab' => 'hanafi', 'fajr_angle' => 19.5];

        self::assertEquals(
            $this->app->make(CalculationParametersFactory::class)->from($overrides),
            $this->app->make(AlFalaqService::class)->parameters($overrides),
        );
    }

    public function test_prayer_times_match_a_direct_core_call(): void
    {
        $coordinates = $this->coordinates();
        $date = $this->date();
        $parameters = $this->app->make(CalculationParametersFactory::class)->from(['method' => 'jakim']);

        $expected = PrayerTimesCalculator::defaultFor($parameters)
            ->calculate($coordinates, $date, $parameters)
            ->toArray();

        self::assertSame($expected, $this->app->make(PrayerTimesService::class)
            ->prayerTimes($coordinates, $date, $parameters)->toArray());
        self::assertSame($expected, $this->app->make(AlFalaqService::class)
            ->prayerTimes($coordinates, $date, $parameters)->toArray());
    }

    public function test_prayer_metadata_matches_a_direct_core_call(): void
    {
        $coordinates = $this->coordinates();
        $date = $this->date();
        $parameters = $this->app->make(CalculationParametersFactory::class)->from(['method' => 'jakim']);

        $expected = PrayerTimesCalculator::defaultFor($parameters)
            ->calculateWithMetadata($coordinates, $date, $parameters)->toArray();

        self::assertSame(
            $expected,
            $this->app->make(PrayerTimesService::class)
                ->prayerTimesWithMetadata($coordinates, $date, $parameters)->toArray(),
        );
        self::assertSame(
            $expected,
            $this->app->make(AlFalaqService::class)
                ->prayerTimesWithMetadata($coordinates, $date, $parameters)->toArray(),
        );
    }

    public function test_qibla_models_match_direct_core_calls(): void
    {
        $coordinates = $this->coordinates();

        self::assertSame(
            QiblaCalculator::default()->calculate($coordinates)->toArray(),
            $this->app->make(QiblaService::class)->qibla($coordinates)->toArray(),
        );
        self::assertSame(
            QiblaCalculator::default()->calculate($coordinates)->toArray(),
            $this->app->make(AlFalaqService::class)->qibla($coordinates)->toArray(),
        );
        self::assertSame(
            QiblaCalculator::wgs84()->calculate($coordinates)->toArray(),
            $this->app->make(QiblaService::class)->qibla($coordinates, 'wgs84')->toArray(),
        );
        self::assertSame(
            QiblaCalculator::wgs84()->calculate($coordinates)->toArray(),
            $this->app->make(AlFalaqService::class)->qibla($coordinates, 'wgs84')->toArray(),
        );
    }

    public function test_qibla_metadata_matches_a_direct_core_call(): void
    {
        $coordinates = $this->coordinates();

        $expected = QiblaCalculator::wgs84()->calculateWithMetadata($coordinates)->toArray();

        self::assertSame(
            $expected,
            $this->app->make(QiblaService::class)->qiblaWithMetadata($coordinates, 'wgs84')->toArray(),
        );
        self::assertSame(
            $expected,
            $this->app->make(AlFalaqService::class)->qiblaWithMetadata($coordinates, 'wgs84')->toArray(),
        );
    }

    public function test_calendar_keys_match_direct_core_calendars(): void
    {
        $manager = $this->app->make(AlFalaqService::class);

        self::assertInstanceOf(TabularCalendar::class, $manager->calendar('tabular'));
        self::assertSame('tabular', $manager->calendar('tabular')->name());
        self::assertInstanceOf(UmmAlQuraCalendar::class, $manager->calendar('uqu'));
        self::assertSame('uqu', $manager->calendar('uqu')->name());

        $mabims = $manager->calendar('mabims:MY');
        self::assertInstanceOf(MabimsCalendar::class, $mabims);
        self::assertSame('mabims', $mabims->name());
        self::assertSame(MabimsCountry::MY, $mabims->country());
        $indonesia = $manager->calendar('mabims:id');
        self::assertInstanceOf(MabimsCalendar::class, $indonesia);
        self::assertSame((new MabimsCalendar(MabimsCountry::ID))->name(), $indonesia->name());
        self::assertSame(MabimsCountry::ID, $indonesia->country());
    }

    public function test_crescent_geometry_matches_a_direct_core_call(): void
    {
        $this->app['config']->set('alfalaq.coordinates', [48.8566, 2.3522]);

        $coordinates = $this->coordinates();
        $date = $this->date();
        $expected = CrescentCalculator::default()->atSunset($coordinates, $date)->toArray();

        self::assertSame(
            $expected,
            $this->app->make(MoonService::class)->crescentGeometry($coordinates, $date)->toArray(),
        );
        self::assertSame(
            $expected,
            $this->app->make(AlFalaqService::class)->crescentGeometry($coordinates, $date)->toArray(),
        );
    }

    public function test_crescent_verdicts_match_a_direct_core_call(): void
    {
        $coordinates = $this->coordinates();
        $date = $this->date();
        $expected = array_map(
            static fn (CrescentVerdict $verdict): array => $verdict->toArray(),
            CrescentCalculator::default()->evaluate($coordinates, $date),
        );
        $actual = array_map(
            static fn (CrescentVerdict $verdict): array => $verdict->toArray(),
            $this->app->make(AlFalaqService::class)->crescentVerdicts($coordinates, $date),
        );

        self::assertSame($expected, $actual);
        self::assertSame(['yallop', 'odeh', 'mabims1992', 'neomabims2021'], array_keys($actual));
        self::assertSame('yallop', $actual['yallop']['criterion']);
        self::assertSame('A', $actual['yallop']['zone']);
    }

    public function test_crescent_metadata_matches_direct_core_calls(): void
    {
        $coordinates = $this->coordinates();
        $date = $this->date();
        $calculator = CrescentCalculator::default();
        $moon = $this->app->make(MoonService::class);
        $manager = $this->app->make(AlFalaqService::class);

        self::assertSame(
            $calculator->atSunsetWithMetadata($coordinates, $date)->toArray(),
            $moon->crescentGeometryWithMetadata($coordinates, $date)->toArray(),
        );
        self::assertSame(
            $calculator->atSunsetWithMetadata($coordinates, $date)->toArray(),
            $manager->crescentGeometryWithMetadata($coordinates, $date)->toArray(),
        );
        self::assertSame(
            $calculator->evaluateWithMetadata($coordinates, $date)->toArray(),
            $moon->crescentEvaluationWithMetadata($coordinates, $date)->toArray(),
        );
        self::assertSame(
            $calculator->evaluateWithMetadata($coordinates, $date)->toArray(),
            $manager->crescentEvaluationWithMetadata($coordinates, $date)->toArray(),
        );
    }

    public function test_hijri_matches_a_direct_core_call(): void
    {
        $instant = new \DateTimeImmutable('2025-03-01 12:00:00', new \DateTimeZone('Asia/Kuala_Lumpur'));
        $calendar = new UmmAlQuraCalendar;
        $converter = GregorianToHijriConverter::default();
        $hijri = $this->app->make(HijriService::class);
        $manager = $this->app->make(AlFalaqService::class);

        self::assertSame(
            $converter->convert($instant, $calendar)->toArray(),
            $hijri->hijri($instant, 'uqu')->toArray(),
        );
        self::assertSame(
            $converter->convert($instant, $calendar)->toArray(),
            $manager->hijri($instant, 'uqu')->toArray(),
        );
        self::assertSame(
            $converter->convertWithMetadata($instant, $calendar)->toArray(),
            $hijri->hijriWithMetadata($instant, 'uqu')->toArray(),
        );
        self::assertSame(
            $converter->convertWithMetadata($instant, $calendar)->toArray(),
            $manager->hijriWithMetadata($instant, 'uqu')->toArray(),
        );
    }

    public function test_hijri_sunset_frame_matches_a_direct_core_call(): void
    {
        $instant = new \DateTimeImmutable('2025-03-01 20:30:00', new \DateTimeZone('Asia/Kuala_Lumpur'));
        $coordinates = $this->coordinates();
        $parameters = $this->app->make(CalculationParametersFactory::class)->from(['method' => 'jakim']);
        $expected = GregorianToHijriConverter::default()
            ->convert($instant, new UmmAlQuraCalendar, $coordinates, $parameters, true)
            ->toArray();

        self::assertSame(
            $expected,
            $this->app->make(HijriService::class)
                ->hijri($instant, 'uqu', $coordinates, ['method' => 'jakim'], true)
                ->toArray(),
        );
        self::assertSame(
            $expected,
            $this->app->make(AlFalaqService::class)
                ->hijri($instant, 'uqu', $coordinates, ['method' => 'jakim'], true)
                ->toArray(),
        );
    }

    public function test_timetable_matches_a_direct_core_call(): void
    {
        $coordinates = $this->coordinates();
        $parameters = $this->app->make(CalculationParametersFactory::class)->from(['method' => 'jakim']);
        $expected = array_map(
            static fn (PrayerSchedule $row): array => $row->toArray(),
            TimetableService::default()->monthly($coordinates, 2025, 3, $parameters),
        );
        $service = $this->app->make(PrayerTimesService::class);
        $manager = $this->app->make(AlFalaqService::class);

        self::assertCount(31, $expected);
        self::assertSame(
            $expected,
            array_map(static fn (PrayerSchedule $row): array => $row->toArray(), $service->timetable(2025, 3, $coordinates, $parameters, 'parity')),
        );
        self::assertSame(
            $expected,
            array_map(static fn (PrayerSchedule $row): array => $row->toArray(), $manager->timetable(2025, 3, $coordinates, $parameters, 'parity')),
        );
    }

    public function test_timetable_metadata_matches_a_direct_core_call(): void
    {
        $coordinates = $this->coordinates();
        $parameters = $this->app->make(CalculationParametersFactory::class)->from(['method' => 'jakim']);
        $expected = array_map(
            static fn (PrayerCalculationOutcome $row): array => $row->toArray(),
            TimetableService::default()->monthlyWithMetadata($coordinates, 2025, 3, $parameters),
        );

        self::assertCount(31, $expected);
        foreach ([$this->app->make(PrayerTimesService::class), $this->app->make(AlFalaqService::class)] as $subject) {
            self::assertSame(
                $expected,
                array_map(
                    static fn (PrayerCalculationOutcome $row): array => $row->toArray(),
                    $subject->timetableWithMetadata(2025, 3, $coordinates, $parameters),
                ),
            );
        }
    }

    public function test_next_prayer_matches_a_direct_core_call(): void
    {
        $service = $this->app->make(PrayerTimesService::class);
        $today = $service->prayerTimes(date: CivilDate::fromYmd(2025, 3, 1));
        $tomorrow = $service->prayerTimes(date: CivilDate::fromYmd(2025, 3, 2));
        $now = new \DateTimeImmutable('2025-03-01 10:00:00', new \DateTimeZone('UTC'));
        $expected = NextPrayerResolver::default()->resolve($today, $tomorrow, $now);

        self::assertInstanceOf(NextPrayer::class, $expected);
        foreach ([$service, $this->app->make(AlFalaqService::class)] as $subject) {
            $actual = $subject->nextPrayer($today, $tomorrow, $now);
            self::assertInstanceOf(NextPrayer::class, $actual);
            self::assertSame($expected->prayer, $actual->prayer);
            self::assertSame($expected->at->format(DATE_ATOM), $actual->at->format(DATE_ATOM));
            self::assertSame($expected->inSeconds, $actual->inSeconds);
        }
    }

    public function test_sunnah_matches_a_direct_core_call(): void
    {
        $coordinates = $this->coordinates();
        $date = CivilDate::fromYmd(2025, 3, 1);
        $parameters = $this->app->make(CalculationParametersFactory::class)->from(['method' => 'jakim']);
        $expected = SunnahCalculator::fromCalculator(
            PrayerTimesCalculator::defaultFor($parameters),
            $coordinates,
            $date,
            $parameters,
        )->calculate();

        self::assertInstanceOf(SunnahTimes::class, $expected);
        foreach ([$this->app->make(PrayerTimesService::class), $this->app->make(AlFalaqService::class)] as $subject) {
            $actual = $subject->sunnah($coordinates, $date, $parameters);
            self::assertInstanceOf(SunnahTimes::class, $actual);
            foreach (['middleOfNight', 'firstThird', 'lastThird', 'fajr', 'maghrib'] as $field) {
                self::assertSame($expected->{$field}->format(DATE_ATOM), $actual->{$field}->format(DATE_ATOM));
            }
        }
    }
}
