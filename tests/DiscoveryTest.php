<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\Laravel\AlFalaqServiceProvider;
use AlFalaq\Laravel\Facades\AlFalaq;
use AlFalaq\Laravel\Facades\PrayerTimes;
use AlFalaq\Laravel\Facades\Qibla;

final class DiscoveryTest extends TestCase
{
    public function test_provider_is_registered_by_testbench(): void
    {
        self::assertNotNull($this->app->getProvider(AlFalaqServiceProvider::class));
    }

    public function test_discovery_manifest_declares_provider_and_m1_aliases(): void
    {
        $path = dirname(__DIR__).'/composer.json';

        /** @var array{extra: array{laravel: array{providers: array<int, class-string>, aliases: array<string, class-string>}}} $manifest */
        $manifest = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame(
            [AlFalaqServiceProvider::class],
            $manifest['extra']['laravel']['providers'],
        );
        self::assertSame([
            'AlFalaq' => AlFalaq::class,
            'PrayerTimes' => PrayerTimes::class,
            'Qibla' => Qibla::class,
        ], $manifest['extra']['laravel']['aliases']);

        // Crescent and Hijri arrive with their services in M3.
        self::assertArrayNotHasKey('Crescent', $manifest['extra']['laravel']['aliases']);
        self::assertArrayNotHasKey('Hijri', $manifest['extra']['laravel']['aliases']);
    }

    public function test_config_is_merged_at_registration(): void
    {
        self::assertSame('jakim', $this->app['config']->get('alfalaq.method'));
        self::assertFalse($this->app['config']->get('alfalaq.cache.enabled'));
    }
}
