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

    public function test_discovery_manifest_declares_provider_and_no_unimplemented_aliases(): void
    {
        $path = dirname(__DIR__).'/composer.json';

        /** @var array{extra: array{laravel: array{providers: array<int, class-string>, aliases?: array<string, class-string>}}} $manifest */
        $manifest = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame(
            [AlFalaqServiceProvider::class],
            $manifest['extra']['laravel']['providers'],
        );
        // Facade aliases are staged with their classes in M1/M3, never ahead of them.
        self::assertArrayNotHasKey('aliases', $manifest['extra']['laravel']);
    }

    public function test_config_is_merged_at_registration(): void
    {
        self::assertSame('jakim', $this->app['config']->get('alfalaq.method'));
        self::assertFalse($this->app['config']->get('alfalaq.cache.enabled'));
    }
}
