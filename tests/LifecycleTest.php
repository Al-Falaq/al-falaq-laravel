<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\AlFalaq\Prayer\Enums\CalculationMethod;
use AlFalaq\AlFalaq\Qibla\Services\QiblaCalculator;
use AlFalaq\AlFalaq\Qibla\Strategies\Wgs84KarneyCalculator;
use AlFalaq\Laravel\AlFalaqServiceProvider;
use AlFalaq\Laravel\Contracts\AlFalaqConfiguration as ConfigurationContract;
use AlFalaq\Laravel\Tests\Doubles\HostConfigTestCase;
use Illuminate\Support\ServiceProvider;

final class LifecycleTest extends HostConfigTestCase
{
    public function test_host_config_keys_survive_the_merge_and_siblings_are_still_present(): void
    {
        $config = $this->app->make(ConfigurationContract::class);

        self::assertSame(CalculationMethod::EGYPTIAN, $config->method());
        self::assertSame('shafi', $config->madhab()->value);
    }

    public function test_qibla_calculator_follows_the_configured_model(): void
    {
        self::assertInstanceOf(
            Wgs84KarneyCalculator::class,
            $this->app->make(QiblaCalculator::class)->geodesy(),
        );
    }

    public function test_config_publish_group_maps_to_the_canonical_config_path(): void
    {
        $paths = ServiceProvider::pathsToPublish(AlFalaqServiceProvider::class, 'alfalaq-config');

        self::assertCount(1, $paths);
        $source = array_key_first($paths);
        self::assertIsString($source);
        self::assertSame(dirname(__DIR__).'/config/alfalaq.php', (string) realpath($source));
        self::assertFileExists($source);
        self::assertSame(config_path('alfalaq.php'), $paths[$source]);
    }
}
