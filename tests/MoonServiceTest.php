<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\AlFalaq\Moon\Services\CrescentCalculator;
use AlFalaq\AlFalaq\Moon\ValueObjects\CrescentGeometry;
use AlFalaq\AlFalaq\Moon\ValueObjects\CrescentVerdict;
use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Laravel\Services\MoonService;
use Illuminate\Support\Facades\Date;

final class MoonServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        Date::setTestNow();
        parent::tearDown();
    }

    public function test_geometry_and_metadata_match_direct_core_calls(): void
    {
        $service = $this->app->make(MoonService::class);
        $coordinates = Coordinates::fromDegrees(3.1390, 101.6869);
        $date = CivilDate::fromYmd(2025, 3, 1);
        $calculator = CrescentCalculator::default();

        self::assertSame(
            $calculator->atSunset($coordinates, $date)->toArray(),
            $service->crescentGeometry(date: $date)->toArray(),
        );
        self::assertSame(
            $calculator->atSunsetWithMetadata($coordinates, $date)->toArray(),
            $service->crescentGeometryWithMetadata(date: $date)->toArray(),
        );
        self::assertInstanceOf(CrescentGeometry::class, $service->crescentGeometry(date: $date));
    }

    public function test_verdicts_match_direct_core_calls_with_fixed_keys(): void
    {
        $service = $this->app->make(MoonService::class);
        $coordinates = Coordinates::fromDegrees(3.1390, 101.6869);
        $date = CivilDate::fromYmd(2025, 3, 1);
        $calculator = CrescentCalculator::default();

        $verdicts = $service->crescentVerdicts(date: $date);

        self::assertSame(
            array_map(static fn (CrescentVerdict $verdict): array => $verdict->toArray(), $calculator->evaluate($coordinates, $date)),
            array_map(static fn (CrescentVerdict $verdict): array => $verdict->toArray(), $verdicts),
        );
        self::assertSame(['yallop', 'odeh', 'mabims1992', 'neomabims2021'], array_keys($verdicts));
        self::assertSame('yallop', $verdicts['yallop']->toArray()['criterion']);
        self::assertSame(
            $calculator->evaluateWithMetadata($coordinates, $date)->toArray(),
            $service->crescentEvaluationWithMetadata(date: $date)->toArray(),
        );
    }

    public function test_explicit_coordinates_win_over_the_config_default(): void
    {
        $this->app['config']->set('alfalaq.coordinates', [48.8566, 2.3522]);

        $service = $this->app->make(MoonService::class);
        $coordinates = Coordinates::fromDegrees(3.1390, 101.6869);
        $date = CivilDate::fromYmd(2025, 3, 1);
        $expected = CrescentCalculator::default()->atSunset($coordinates, $date)->toArray();

        self::assertSame($expected, $service->crescentGeometry($coordinates, $date)->toArray());
        self::assertSame($expected, $service->crescentGeometry([3.1390, 101.6869], $date)->toArray());
        self::assertNotSame($expected, $service->crescentGeometry(date: $date)->toArray());
    }

    public function test_explicit_coordinates_do_not_read_a_malformed_config_default(): void
    {
        $this->app['config']->set('alfalaq.coordinates', 'not-a-pair');

        $actual = $this->app->make(MoonService::class)->crescentGeometry(
            [3.1390, 101.6869],
            CivilDate::fromYmd(2025, 3, 1),
        );

        self::assertSame(
            CrescentCalculator::default()->atSunset(
                Coordinates::fromDegrees(3.1390, 101.6869),
                CivilDate::fromYmd(2025, 3, 1),
            )->toArray(),
            $actual->toArray(),
        );
    }

    public function test_datetime_interface_reads_the_instants_own_zone(): void
    {
        // 20:30 UTC is 04:30 the next day in Kuala Lumpur; the geometry must
        // use 2025-03-01, not the configured zone's wall date.
        $instant = new \DateTimeImmutable('2025-03-01 20:30:00', new \DateTimeZone('UTC'));
        $expected = CrescentCalculator::default()->atSunset(
            Coordinates::fromDegrees(3.1390, 101.6869),
            CivilDate::fromDateTime($instant),
        );

        self::assertSame(
            $expected->toArray(),
            $this->app->make(MoonService::class)->crescentGeometry(date: $instant)->toArray(),
        );
    }

    public function test_omitted_date_resolves_today_in_the_configured_zone(): void
    {
        Date::setTestNow('2025-03-01 20:30:00');

        $expected = CrescentCalculator::default()->atSunset(
            Coordinates::fromDegrees(3.1390, 101.6869),
            CivilDate::fromYmd(2025, 3, 2),
        );

        self::assertSame(
            $expected->toArray(),
            $this->app->make(MoonService::class)->crescentGeometry()->toArray(),
        );
    }

    public function test_malformed_coordinates_are_rejected(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('coordinates');

        $this->app->make(MoonService::class)->crescentGeometry(['a', 101.6869]);
    }

    public function test_missing_configured_coordinates_are_rejected(): void
    {
        $this->app['config']->set('alfalaq.coordinates', null);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('alfalaq.coordinates');

        $this->app->make(MoonService::class)->crescentGeometry();
    }
}
