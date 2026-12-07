<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\AlFalaq\Prayer\Enums\CalculationMethod;
use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Laravel\Factories\CalculationParametersFactory;
use AlFalaq\Laravel\Factories\CoordinatesFactory;

final class FactoryTest extends TestCase
{
    public function test_parameters_factory_uses_the_configured_preset(): void
    {
        $parameters = $this->app->make(CalculationParametersFactory::class)->from();
        $values = $parameters->toArray();

        self::assertSame('jakim', $values['method']);
        self::assertSame('shafi', $values['madhab']);
        self::assertSame(0.0, $values['elevation_m']);
    }

    public function test_parameters_factory_applies_call_overrides_on_top_of_config(): void
    {
        $parameters = $this->app->make(CalculationParametersFactory::class)->from([
            'method' => 'egyptian',
            'madhab' => 'hanafi',
            'fajr_angle' => 19.5,
        ]);
        $values = $parameters->toArray();

        self::assertSame('egyptian', $values['method']);
        self::assertSame('hanafi', $values['madhab']);
        self::assertSame(19.5, $values['fajr_angle_degrees']);
    }

    public function test_parameters_factory_for_method_uses_that_presets_defaults(): void
    {
        $factory = $this->app->make(CalculationParametersFactory::class);

        self::assertSame(
            CalculationMethod::QATAR->value,
            $factory->for(CalculationMethod::QATAR)->toArray()['method'],
        );
        self::assertSame(
            CalculationMethod::KARACHI->value,
            $factory->for('karachi')->toArray()['method'],
        );
    }

    public function test_unknown_override_key_throws_validation_exception_naming_the_key(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('parameters.unknown_key');

        $this->app->make(CalculationParametersFactory::class)->from(['unknown_key' => 1]);
    }

    public function test_coordinates_factory_accepts_pairs_and_uses_config_default(): void
    {
        $factory = $this->app->make(CoordinatesFactory::class);

        self::assertSame(3.1390, $factory->from([3.1390, 101.6869])?->latitude);
        self::assertEquals(
            Coordinates::fromDegrees(1.3521, 103.8198),
            $factory->from(null, [1.3521, 103.8198]),
        );
        self::assertNull($factory->from(null));
    }

    public function test_coordinates_factory_rejects_non_numeric_pair(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('coordinates');

        $this->app->make(CoordinatesFactory::class)->from(['3.1390', '101.6869']);
    }
}
