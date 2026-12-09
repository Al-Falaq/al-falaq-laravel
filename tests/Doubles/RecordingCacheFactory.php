<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests\Doubles;

use Illuminate\Contracts\Cache\Factory;
use Illuminate\Contracts\Cache\Repository;

final class RecordingCacheFactory implements Factory
{
    public int $storeCalls = 0;

    public function __construct(private readonly Repository $repository) {}

    public function store($name = null)
    {
        $this->storeCalls++;

        return $this->repository;
    }
}
