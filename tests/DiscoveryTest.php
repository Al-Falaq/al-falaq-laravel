<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\Laravel\AlFalaqServiceProvider;

final class DiscoveryTest extends TestCase
{
    public function test_provider_is_registered_by_testbench(): void
    {
        self::assertNotNull($this->app->getProvider(AlFalaqServiceProvider::class));
    }

    public function test_discovery_manifest_declares_provider_and_all_facade_aliases(): void
    {
        $path = dirname(__DIR__).'/composer.json';
        $manifest = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

        self::assertContains(
            AlFalaqServiceProvider::class,
            $manifest['extra']['laravel']['providers'],
        );
        self::assertSame([
            'AlFalaq' => 'AlFalaq\\Laravel\\Facades\\AlFalaq',
            'PrayerTimes' => 'AlFalaq\\Laravel\\Facades\\PrayerTimes',
            'Qibla' => 'AlFalaq\\Laravel\\Facades\\Qibla',
            'Crescent' => 'AlFalaq\\Laravel\\Facades\\Crescent',
            'Hijri' => 'AlFalaq\\Laravel\\Facades\\Hijri',
        ], $manifest['extra']['laravel']['aliases']);
    }

    public function test_config_is_merged_at_registration(): void
    {
        self::assertSame('jakim', $this->app['config']->get('alfalaq.method'));
        self::assertFalse($this->app['config']->get('alfalaq.cache.enabled'));
    }
}
