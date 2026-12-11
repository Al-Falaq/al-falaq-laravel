<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Caching;

/** Registry of every TimetableService instance created by the package's default binding. */
final class DefaultTimetableMarker
{
    /** @var \WeakMap<object, true> */
    private \WeakMap $services;

    public function __construct()
    {
        $this->services = new \WeakMap;
    }

    /** Remember one default-binding instance without retaining it. */
    public function remember(object $service): void
    {
        $this->services[$service] = true;
    }

    /** Whether this exact instance came from the package's default binding. */
    public function knows(object $service): bool
    {
        return ($this->services[$service] ?? false) === true;
    }
}
