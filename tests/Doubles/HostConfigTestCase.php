<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests\Doubles;

use AlFalaq\Laravel\Tests\TestCase;
use Illuminate\Foundation\Application;

abstract class HostConfigTestCase extends TestCase
{
    /**
     * Host values must survive the provider's first-level config merge.
     *
     * @param  Application  $app
     */
    protected function defineEnvironment($app): void
    {
        $app['config']->set('alfalaq.method', 'egyptian');
        $app['config']->set('alfalaq.qibla', 'wgs84');
    }
}
