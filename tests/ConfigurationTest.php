<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\AlFalaq\Hijri\Enums\MabimsCountry;
use AlFalaq\AlFalaq\Prayer\Enums\CalculationMethod;
use AlFalaq\AlFalaq\Prayer\Enums\Madhab;
use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\Laravel\AlFalaqConfiguration;
use AlFalaq\Laravel\Contracts\AlFalaqConfiguration as ConfigurationContract;

final class ConfigurationTest extends TestCase
{
    public function test_defaults_are_read_from_the_canonical_config(): void
    {
        $config = $this->app->make(ConfigurationContract::class);

        self::assertInstanceOf(AlFalaqConfiguration::class, $config);
        self::assertSame(CalculationMethod::JAKIM, $config->method());
        self::assertSame(Madhab::SHAFI, $config->madhab());
        self::assertSame('UTC', $config->timezone()->getName());
        self::assertSame(3.1390, $config->coordinates()?->latitude);
        self::assertSame(MabimsCountry::MY, $config->mabimsCountry());
        self::assertSame('uqu', $config->calendarKey());
        self::assertSame('spherical', $config->qiblaModel());
        self::assertSame([
            'enabled' => false,
            'store' => null,
            'ttl' => null,
            'prefix' => 'alfalaq:',
        ], $config->cache());
    }

    public function test_first_level_override_leaves_sibling_keys_intact(): void
    {
        $this->app['config']->set('alfalaq.method', 'egyptian');

        $config = $this->app->make(ConfigurationContract::class);

        self::assertSame(CalculationMethod::EGYPTIAN, $config->method());
        self::assertSame(Madhab::SHAFI, $config->madhab());
    }

    public function test_invalid_enum_value_throws_validation_exception_naming_the_key(): void
    {
        $this->app['config']->set('alfalaq.method', 'not-a-method');

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('alfalaq.method');

        $this->app->make(ConfigurationContract::class)->method();
    }

    public function test_invalid_timezone_throws_validation_exception_naming_the_key(): void
    {
        $this->app['config']->set('alfalaq.timezone', 'Mars/Olympus');

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('alfalaq.timezone');

        $this->app->make(ConfigurationContract::class)->timezone();
    }

    public function test_invalid_coordinates_throw_validation_exception_naming_the_key(): void
    {
        $this->app['config']->set('alfalaq.coordinates', ['not-a-number', 101.6869]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('alfalaq.coordinates');

        $this->app->make(ConfigurationContract::class)->coordinates();
    }

    public function test_invalid_isha_rule_shape_throws_validation_exception_naming_the_key(): void
    {
        $this->app['config']->set('alfalaq.isha', ['type' => 'degrees', 'angle' => 18.0]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('alfalaq.isha');

        $this->app->make(ConfigurationContract::class)->isha();
    }
}
