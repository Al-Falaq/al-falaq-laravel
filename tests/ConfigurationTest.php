<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\AlFalaq\Hijri\Enums\MabimsCountry;
use AlFalaq\AlFalaq\Prayer\Enums\CalculationMethod;
use AlFalaq\AlFalaq\Prayer\Enums\Madhab;
use AlFalaq\AlFalaq\Prayer\Enums\Prayer;
use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\Laravel\AlFalaqConfiguration;
use AlFalaq\Laravel\Contracts\AlFalaqConfiguration as ConfigurationContract;
use PHPUnit\Framework\Attributes\DataProvider;

final class ConfigurationTest extends TestCase
{
    public function test_defaults_are_read_from_the_canonical_config(): void
    {
        $config = $this->app->make(ConfigurationContract::class);

        self::assertInstanceOf(AlFalaqConfiguration::class, $config);
        self::assertSame(CalculationMethod::JAKIM, $config->method());
        self::assertSame(Madhab::SHAFI, $config->madhab());
        self::assertSame('Asia/Kuala_Lumpur', $config->timezone()->getName());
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

    /**
     * @return array<string, array{0: string, 1: mixed, 2?: string|null}>
     */
    public static function invalidConfigValues(): array
    {
        return [
            'method not string' => ['method', 123],
            'high latitude enum' => ['high_latitude_rule', 'nope'],
            'polar enum' => ['polar_circle_rule', 'nope'],
            'fajr angle numeric' => ['fajr_angle', '18'],
            'isha scalar' => ['isha', 'angle'],
            'isha missing type' => ['isha', ['angle' => 18.0]],
            'isha angle value' => ['isha', ['type' => 'angle', 'angle' => 'x']],
            'isha minutes value' => ['isha', ['type' => 'interval', 'minutes' => '90']],
            'isha type' => ['isha', ['type' => 'nope']],
            'maghrib scalar' => ['maghrib', 1],
            'maghrib missing type' => ['maghrib', ['angle' => 5.0]],
            'maghrib angle value' => ['maghrib', ['type' => 'angle', 'angle' => 'x']],
            'maghrib minutes value' => ['maghrib', ['type' => 'interval', 'minutes' => '5']],
            'maghrib type' => ['maghrib', ['type' => 'nope']],
            'elevation numeric' => ['elevation_m', '0'],
            'ramadan boolean' => ['ramadan', 'yes'],
            'adjustments array' => ['adjustments', 'nope'],
            'adjustments prayer' => ['adjustments', ['nope' => 1]],
            'adjustments minutes' => ['adjustments', ['fajr' => '2']],
            'coordinates scalar' => ['coordinates', 'nope'],
            'timezone numeric' => ['timezone', 123],
            'qibla model' => ['qibla', 'flat'],
            'calendar key' => ['calendar', 'bad'],
            'calendar country' => ['calendar', 'mabims:XX', 'alfalaq.calendar'],
            'mabims country' => ['mabims_country', 'XX'],
            'cache scalar' => ['cache', 'nope'],
            'cache enabled' => ['cache', ['enabled' => 'yes']],
            'cache store' => ['cache', ['store' => 123]],
            'cache ttl' => ['cache', ['ttl' => '60']],
            'cache ttl zero' => ['cache', ['ttl' => 0]],
            'cache ttl negative' => ['cache', ['ttl' => -1]],
            'cache prefix' => ['cache', ['prefix' => 123]],
        ];
    }

    #[DataProvider('invalidConfigValues')]
    public function test_invalid_config_values_name_the_offending_key(string $key, mixed $value, ?string $expectedKey = null): void
    {
        $this->app['config']->set('alfalaq.'.$key, $value);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage($expectedKey ?? 'alfalaq.'.$key);

        $method = match ($key) {
            'qibla' => 'qiblaModel',
            'calendar' => 'calendarKey',
            'mabims_country' => 'mabimsCountry',
            'ramadan' => 'isRamadan',
            'high_latitude_rule' => 'highLatitudeRule',
            'polar_circle_rule' => 'polarCircleRule',
            'fajr_angle' => 'fajrAngle',
            'elevation_m' => 'elevationM',
            default => $key,
        };

        $this->app->make(ConfigurationContract::class)->{$method}();
    }

    public function test_optional_rules_and_variants_are_built(): void
    {
        $this->app['config']->set('alfalaq.fajr_angle', 18.0);
        $this->app['config']->set('alfalaq.isha', ['type' => 'angle', 'angle' => 18.0]);
        $this->app['config']->set('alfalaq.maghrib', ['type' => 'interval', 'minutes' => 5]);

        $config = $this->app->make(ConfigurationContract::class);

        self::assertSame(18.0, $config->fajrAngle());
        self::assertSame(18.0, $config->isha()?->angle());
        self::assertSame(5, $config->maghrib()?->minutesAfterSunset());
    }

    public function test_absent_optional_keys_use_false_defaults(): void
    {
        $this->app['config']->set('alfalaq', []);

        $config = $this->app->make(ConfigurationContract::class);

        self::assertFalse($config->isRamadan());
        self::assertFalse($config->cache()['enabled']);
    }

    public function test_numeric_config_angles_are_normalised_to_floats(): void
    {
        $this->app['config']->set('alfalaq.fajr_angle', 18);
        $this->app['config']->set('alfalaq.isha', ['type' => 'angle', 'angle' => 18]);
        $this->app['config']->set('alfalaq.maghrib', ['type' => 'angle', 'angle' => 5.0]);

        $config = $this->app->make(ConfigurationContract::class);

        self::assertSame(18.0, $config->fajrAngle());
        self::assertSame(18.0, $config->isha()?->angle());
        self::assertSame(5.0, $config->maghrib()?->angle());
    }

    public function test_invalid_madhab_names_the_key(): void
    {
        $this->app['config']->set('alfalaq.madhab', 'nope');

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('alfalaq.madhab');

        $this->app->make(ConfigurationContract::class)->madhab();
    }

    public function test_interval_isha_is_supported(): void
    {
        $this->app['config']->set('alfalaq.isha', ['type' => 'interval', 'minutes' => 90]);

        self::assertSame(90, $this->app->make(ConfigurationContract::class)->isha()?->minutesAfterMaghrib());
    }

    public function test_cache_settings_round_trip(): void
    {
        $this->app['config']->set('alfalaq.cache', [
            'enabled' => true,
            'store' => 'redis',
            'ttl' => 60,
            'prefix' => 'x:',
        ]);

        self::assertSame([
            'enabled' => true,
            'store' => 'redis',
            'ttl' => 60,
            'prefix' => 'x:',
        ], $this->app->make(ConfigurationContract::class)->cache());
    }

    public function test_cache_ttl_of_one_second_is_accepted(): void
    {
        $this->app['config']->set('alfalaq.cache', ['enabled' => true, 'store' => null, 'ttl' => 1, 'prefix' => 'alfalaq:']);

        self::assertSame(1, $this->app->make(ConfigurationContract::class)->cache()['ttl']);
    }

    public function test_null_coordinates_and_mabims_calendar_key(): void
    {
        $this->app['config']->set('alfalaq.coordinates', null);
        $this->app['config']->set('alfalaq.calendar', 'mabims:id');
        $this->app['config']->set('alfalaq.mabims_country', 'my');

        $config = $this->app->make(ConfigurationContract::class);

        self::assertNull($config->coordinates());
        self::assertSame('mabims:id', $config->calendarKey());
        self::assertSame(MabimsCountry::MY, $config->mabimsCountry());
    }

    public function test_valid_adjustments_and_ramadan_flag(): void
    {
        $this->app['config']->set('alfalaq.adjustments', ['fajr' => 2]);
        $this->app['config']->set('alfalaq.ramadan', true);

        $config = $this->app->make(ConfigurationContract::class);

        self::assertSame(2, $config->adjustments()->for(Prayer::FAJR));
        self::assertTrue($config->isRamadan());
    }

    public function test_invalid_isha_rule_shape_throws_validation_exception_naming_the_key(): void
    {
        $this->app['config']->set('alfalaq.isha', ['type' => 'degrees', 'angle' => 18.0]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('alfalaq.isha');

        $this->app->make(ConfigurationContract::class)->isha();
    }
}
