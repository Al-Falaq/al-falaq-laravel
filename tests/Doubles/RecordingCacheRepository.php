<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests\Doubles;

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;

final class RecordingCacheRepository extends Repository
{
    /** @var list<string> */
    public array $calls = [];

    public bool $failReads = false;

    public bool $failWrites = false;

    public function __construct()
    {
        parent::__construct(new ArrayStore);
    }

    /** @param  \UnitEnum|array<array-key, mixed>|string  $key @param  mixed  $default */
    public function get($key, $default = null): mixed
    {
        $this->calls[] = 'get';

        if ($this->failReads) {
            throw new \RuntimeException('store down');
        }

        return parent::get($key, $default);
    }

    /** @param  \UnitEnum|array<array-key, mixed>|string  $key @param  mixed  $value @param  mixed  $ttl */
    public function put($key, $value, $ttl = null)
    {
        $this->calls[] = 'put';

        if ($this->failWrites) {
            throw new \RuntimeException('store down');
        }

        return parent::put($key, $value, $ttl);
    }

    /** @param  \UnitEnum|string  $key @param  mixed  $value */
    public function forever($key, $value)
    {
        $this->calls[] = 'forever';

        if ($this->failWrites) {
            throw new \RuntimeException('store down');
        }

        return parent::forever($key, $value);
    }
}
