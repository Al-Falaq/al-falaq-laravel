<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests\Doubles;

use AlFalaq\Laravel\Tests\TestCase;
use Illuminate\Foundation\Application;

abstract class HostConfigTestCase extends TestCase
{
    /**
     * Seed host values before RegisterProviders runs mergeConfigFrom().
     *
     * @param  Application  $app
     */
    protected function resolveApplicationConfiguration($app): void
    {
        parent::resolveApplicationConfiguration($app);

        $app['config']->set('alfalaq.method', 'egyptian');
        $app['config']->set('alfalaq.qibla', 'wgs84');
    }
}
