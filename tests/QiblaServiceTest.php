<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\AlFalaq\Qibla\Services\QiblaCalculator;
use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Laravel\Contracts\AlFalaqService;
use AlFalaq\Laravel\Services\QiblaService;

final class QiblaServiceTest extends TestCase
{
    public function test_defaults_to_configured_spherical_model(): void
    {
        $coordinates = Coordinates::fromDegrees(3.1390, 101.6869);

        self::assertSame(
            QiblaCalculator::default()->calculate($coordinates)->toArray(),
            $this->app->make(QiblaService::class)->qibla($coordinates)->toArray(),
        );
    }

    public function test_model_override_selects_wgs84(): void
    {
        $coordinates = Coordinates::fromDegrees(3.1390, 101.6869);

        self::assertSame(
            QiblaCalculator::wgs84()->calculate($coordinates)->toArray(),
            $this->app->make(QiblaService::class)->qibla($coordinates, 'wgs84')->toArray(),
        );
    }

    public function test_follows_configured_wgs84_model(): void
    {
        $this->app['config']->set('alfalaq.qibla', 'wgs84');
        $coordinates = Coordinates::fromDegrees(3.1390, 101.6869);

        self::assertSame(
            QiblaCalculator::wgs84()->calculate($coordinates)->toArray(),
            $this->app->make(QiblaService::class)->qibla($coordinates)->toArray(),
        );
    }

    public function test_configured_model_honours_the_container_binding(): void
    {
        $this->app->instance(QiblaCalculator::class, QiblaCalculator::wgs84());
        $coordinates = Coordinates::fromDegrees(3.1390, 101.6869);
        $expected = QiblaCalculator::wgs84()->calculate($coordinates)->toArray();

        self::assertSame($expected, $this->app->make(QiblaService::class)->qibla($coordinates)->toArray());
        self::assertSame($expected, $this->app->make(AlFalaqService::class)->qibla($coordinates)->toArray());
    }

    public function test_explicit_model_ignores_the_container_binding(): void
    {
        $this->app->instance(QiblaCalculator::class, QiblaCalculator::wgs84());
        $coordinates = Coordinates::fromDegrees(3.1390, 101.6869);

        self::assertSame(
            QiblaCalculator::default()->calculate($coordinates)->toArray(),
            $this->app->make(QiblaService::class)->qibla($coordinates, 'spherical')->toArray(),
        );
    }

    public function test_explicit_values_do_not_read_invalid_configuration(): void
    {
        $this->app['config']->set('alfalaq.qibla', 'not-a-model');
        $this->app['config']->set('alfalaq.coordinates', 'not-a-pair');
        $coordinates = Coordinates::fromDegrees(3.1390, 101.6869);

        self::assertSame(
            QiblaCalculator::wgs84()->calculate($coordinates)->toArray(),
            $this->app->make(QiblaService::class)->qibla($coordinates, 'wgs84')->toArray(),
        );
    }

    public function test_metadata_sibling_returns_the_core_outcome(): void
    {
        $coordinates = Coordinates::fromDegrees(3.1390, 101.6869);
        $service = $this->app->make(QiblaService::class);

        self::assertSame(
            QiblaCalculator::default()->calculateWithMetadata($coordinates)->toArray(),
            $service->qiblaWithMetadata($coordinates)->toArray(),
        );
    }

    public function test_invalid_model_message_has_no_control_characters(): void
    {
        try {
            $this->app->make(QiblaService::class)->qibla(null, "flat\nFAKE ENTRY");
            self::fail('Expected a ValidationException.');
        } catch (ValidationException $exception) {
            self::assertStringNotContainsString("\n", $exception->getMessage());
        }
    }

    public function test_unknown_model_throws_validation_exception(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('qibla');

        $this->app->make(QiblaService::class)->qibla([3.1390, 101.6869], 'flat');
    }
}
