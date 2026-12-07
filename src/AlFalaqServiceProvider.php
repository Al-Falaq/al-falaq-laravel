<?php

declare(strict_types=1);

namespace AlFalaq\Laravel;

use Illuminate\Support\ServiceProvider;

final class AlFalaqServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/alfalaq.php', 'alfalaq');
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/alfalaq.php' => config_path('alfalaq.php'),
        ], 'alfalaq-config');
    }
}
