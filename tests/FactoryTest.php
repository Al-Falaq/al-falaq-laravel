<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\AlFalaq\Prayer\Enums\CalculationMethod;
use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Laravel\Factories\CalculationParametersFactory;
use AlFalaq\Laravel\Factories\CoordinatesFactory;
use PHPUnit\Framework\Attributes\DataProvider;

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

    public function test_for_method_keeps_call_overrides(): void
    {
        $values = $this->app->make(CalculationParametersFactory::class)
            ->for(CalculationMethod::QATAR, ['madhab' => 'hanafi', 'fajr_angle' => 18.0])
            ->toArray();

        self::assertSame('qatar', $values['method']);
        self::assertSame('hanafi', $values['madhab']);
        self::assertSame(18.0, $values['fajr_angle_degrees']);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidOverrides(): array
    {
        return [
            'method type' => [['method' => 1], 'parameters.method'],
            'method value' => [['method' => 'nope'], 'parameters.method'],
            'madhab type' => [['madhab' => 1], 'parameters.madhab'],
            'high latitude value' => [['high_latitude_rule' => 'nope'], 'parameters.high_latitude_rule'],
            'polar type' => [['polar_circle_rule' => 1], 'parameters.polar_circle_rule'],
            'fajr type' => [['fajr_angle' => '18'], 'parameters.fajr_angle'],
            'elevation type' => [['elevation_m' => '100'], 'parameters.elevation_m'],
            'ramadan type' => [['ramadan' => 'yes'], 'parameters.ramadan'],
            'isha scalar' => [['isha' => 1], 'parameters.isha'],
            'isha missing type' => [['isha' => ['angle' => 18.0]], 'Invalid parameters.isha: expected rule array.'],
            'isha type' => [['isha' => ['type' => 'nope']], 'parameters.isha.type'],
            'isha angle' => [['isha' => ['type' => 'angle', 'angle' => '18']], 'parameters.isha.angle'],
            'isha minutes' => [['isha' => ['type' => 'interval', 'minutes' => '90']], 'parameters.isha.minutes'],
            'maghrib scalar' => [['maghrib' => 1], 'parameters.maghrib'],
            'maghrib missing type' => [['maghrib' => ['angle' => 5.0]], 'Invalid parameters.maghrib: expected rule array.'],
            'maghrib type' => [['maghrib' => ['type' => 'nope']], 'parameters.maghrib.type'],
            'maghrib angle' => [['maghrib' => ['type' => 'angle', 'angle' => '5']], 'parameters.maghrib.angle'],
            'maghrib minutes' => [['maghrib' => ['type' => 'interval', 'minutes' => '5']], 'parameters.maghrib.minutes'],
            'adjustments scalar' => [['adjustments' => 'x'], 'parameters.adjustments'],
            'adjustments prayer' => [['adjustments' => ['nope' => 1]], 'parameters.adjustments'],
            'adjustments minutes' => [['adjustments' => ['fajr' => '2']], 'parameters.adjustments'],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidOverrides')]
    public function test_invalid_overrides_name_the_offending_key(array $overrides, string $message): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage($message);

        $this->app->make(CalculationParametersFactory::class)->from($overrides);
    }

    public function test_all_override_variants_are_applied(): void
    {
        $values = $this->app->make(CalculationParametersFactory::class)->from([
            'method' => 'umm_al_qura',
            'ramadan' => true,
            'polar_circle_rule' => 'nearest_day',
            'isha' => ['type' => 'angle', 'angle' => 18.0],
            'maghrib' => ['type' => 'angle', 'angle' => 5.0],
            'adjustments' => ['fajr' => 2],
            'elevation_m' => 100.0,
        ])->toArray();

        self::assertSame('umm_al_qura', $values['method']);
        self::assertTrue($values['is_ramadan']);
        self::assertSame('nearest_day', $values['polar_circle_rule']);
        self::assertSame(18.0, $values['isha_rule']['angle_degrees']);
        self::assertSame(5.0, $values['maghrib_rule']['angle_degrees']);
        self::assertSame(100.0, $values['elevation_m']);
        self::assertSame(2, $values['adjustments']['fajr']);
    }

    public function test_config_values_are_applied_without_overrides(): void
    {
        $this->app['config']->set('alfalaq.method', 'umm_al_qura');
        $this->app['config']->set('alfalaq.madhab', 'hanafi');
        $this->app['config']->set('alfalaq.high_latitude_rule', 'seventh_of_night');
        $this->app['config']->set('alfalaq.polar_circle_rule', 'nearest_day');
        $this->app['config']->set('alfalaq.fajr_angle', 19.5);
        $this->app['config']->set('alfalaq.isha', ['type' => 'interval', 'minutes' => 75]);
        $this->app['config']->set('alfalaq.maghrib', ['type' => 'angle', 'angle' => 5.0]);
        $this->app['config']->set('alfalaq.elevation_m', 100.0);
        $this->app['config']->set('alfalaq.ramadan', true);
        $this->app['config']->set('alfalaq.adjustments', ['fajr' => 2]);

        $values = $this->app->make(CalculationParametersFactory::class)->from()->toArray();

        self::assertSame('umm_al_qura', $values['method']);
        self::assertSame('hanafi', $values['madhab']);
        self::assertSame('seventh_of_night', $values['high_latitude_rule']);
        self::assertSame('nearest_day', $values['polar_circle_rule']);
        self::assertSame(19.5, $values['fajr_angle_degrees']);
        self::assertSame(75, $values['isha_rule']['minutes']);
        self::assertSame(5.0, $values['maghrib_rule']['angle_degrees']);
        self::assertSame(100.0, $values['elevation_m']);
        self::assertTrue($values['is_ramadan']);
        self::assertSame(2, $values['adjustments']['fajr']);
    }

    public function test_interval_rule_variants_are_applied(): void
    {
        $values = $this->app->make(CalculationParametersFactory::class)->from([
            'isha' => ['type' => 'interval', 'minutes' => 90],
            'maghrib' => ['type' => 'interval', 'minutes' => 5],
        ])->toArray();

        self::assertSame(90, $values['isha_rule']['minutes']);
        self::assertSame(5, $values['maghrib_rule']['minutes']);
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

    public function test_integer_angles_are_normalised(): void
    {
        $values = $this->app->make(CalculationParametersFactory::class)
            ->from(['fajr_angle' => 19])
            ->toArray();

        self::assertSame(19.0, $values['fajr_angle_degrees']);
    }

    public function test_integer_coordinate_axes_are_accepted(): void
    {
        self::assertEquals(
            Coordinates::fromDegrees(60.0, 17.0),
            $this->app->make(CoordinatesFactory::class)->from([60, 17]),
        );
    }

    public function test_coordinates_instance_is_used_verbatim(): void
    {
        $coordinates = Coordinates::fromDegrees(1.0, 2.0);

        self::assertSame($coordinates, $this->app->make(CoordinatesFactory::class)->from($coordinates));
    }

    public function test_coordinates_factory_rejects_non_numeric_pair(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('coordinates');

        $this->app->make(CoordinatesFactory::class)->from(['3.1390', '101.6869']);
    }

    public function test_coordinates_factory_rejects_non_positional_pair(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('coordinates');

        $this->app->make(CoordinatesFactory::class)->from([1 => 3.0, 2 => 101.0]);
    }
}
