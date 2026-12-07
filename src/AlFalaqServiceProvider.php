<?php

declare(strict_types=1);

namespace AlFalaq\Laravel;

use AlFalaq\Laravel\Contracts\AlFalaqConfiguration as ConfigurationContract;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\ServiceProvider;

final class AlFalaqServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/alfalaq.php', 'alfalaq');

        $this->app->singleton(
            ConfigurationContract::class,
            fn (Container $app): ConfigurationContract => new AlFalaqConfiguration(
                $app->make(Repository::class),
            ),
        );
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/alfalaq.php' => config_path('alfalaq.php'),
        ], 'alfalaq-config');
    }
}
