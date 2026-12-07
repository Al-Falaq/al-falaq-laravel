<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Factories;

use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;

final class CoordinatesFactory
{
    /**
     * @param  array<int, mixed>|null  $value
     * @param  array<int, mixed>|null  $configDefault
     */
    public function from(Coordinates|array|null $value, ?array $configDefault = null): ?Coordinates
    {
        if ($value instanceof Coordinates) {
            return $value;
        }

        if ($value === null) {
            return $configDefault === null ? null : $this->fromPair($configDefault, 'alfalaq.coordinates');
        }

        return $this->fromPair($value, 'coordinates');
    }

    /**
     * @param  array<array-key, mixed>  $pair
     */
    private function fromPair(array $pair, string $key): Coordinates
    {
        if (count($pair) !== 2 || ! array_key_exists(0, $pair) || ! array_key_exists(1, $pair)) {
            throw new ValidationException(sprintf('Invalid %s: expected [latitude, longitude].', $key));
        }

        foreach ($pair as $axis) {
            if (! is_int($axis) && ! is_float($axis)) {
                throw new ValidationException(sprintf('Invalid %s: expected numeric degrees.', $key));
            }
        }

        return Coordinates::fromDegrees($pair[0], $pair[1]);
    }
}
