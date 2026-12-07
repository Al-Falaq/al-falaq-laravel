<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests\Doubles;

use AlFalaq\Laravel\Contracts\Clock;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\ServiceProvider;

final class SpyClockProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Clock::class, fn (Container $app): Clock => new SpyClock());
    }
}
