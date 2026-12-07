<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Contracts;

interface Clock
{
    /**
     * Explicit, zero-offset UTC instant at the application edge.
     */
    public function nowUtc(): \DateTimeImmutable;
}
