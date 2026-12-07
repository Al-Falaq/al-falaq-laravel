<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests;

use AlFalaq\Laravel\AlFalaqServiceProvider;
use AlFalaq\Laravel\Facades\AlFalaq;
use AlFalaq\Laravel\Facades\PrayerTimes;
use AlFalaq\Laravel\Facades\Qibla;
use Illuminate\Foundation\Application;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    /** @var Application */
    protected $app;

    /**
     * @param  Application  $app
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [AlFalaqServiceProvider::class];
    }

    /**
     * M1 registers the three facades whose services now exist.
     *
     * @param  Application  $app
     * @return array<string, class-string>
     */
    protected function getPackageAliases($app): array
    {
        return [
            'AlFalaq' => AlFalaq::class,
            'PrayerTimes' => PrayerTimes::class,
            'Qibla' => Qibla::class,
        ];
    }
}
