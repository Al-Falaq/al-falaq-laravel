<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\AlFalaq\Prayer\Enums\CalculationMethod;
use AlFalaq\Laravel\Contracts\AlFalaqConfiguration as ConfigurationContract;

use function Orchestra\Testbench\artisan;

final class ConfigCacheTest extends TestCase
{
    public function test_config_file_contains_only_serialisable_data(): void
    {
        $path = dirname(__DIR__).'/config/alfalaq.php';
        $source = (string) file_get_contents($path);

        self::assertStringNotContainsString('function (', $source);
        self::assertStringNotContainsString('fn(', $source);
        self::assertStringNotContainsString('env(', $source);

        $values = require $path;
        $temp = tempnam(sys_get_temp_dir(), 'alfalaq-config-');
        self::assertNotFalse($temp);

        try {
            file_put_contents($temp, '<?php return '.var_export($values, true).';');
            self::assertSame($values, require $temp);
        } finally {
            unlink($temp);
        }
    }

    public function test_config_cache_command_succeeds_and_provider_still_resolves(): void
    {
        try {
            self::assertSame(0, artisan($this, 'config:cache'));

            $cached = $this->createApplication();
            self::assertTrue($cached->configurationIsCached());
            self::assertSame(
                CalculationMethod::JAKIM,
                $cached->make(ConfigurationContract::class)->method(),
            );
        } finally {
            self::assertSame(0, artisan($this, 'config:clear'));
        }
    }
}
