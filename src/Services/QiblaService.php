<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Services;

use AlFalaq\AlFalaq\Qibla\Services\QiblaCalculator;
use AlFalaq\AlFalaq\Qibla\ValueObjects\QiblaCalculationOutcome;
use AlFalaq\AlFalaq\Qibla\ValueObjects\QiblaResult;
use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Laravel\Contracts\AlFalaqConfiguration;
use AlFalaq\Laravel\Factories\CoordinatesFactory;

final readonly class QiblaService
{
    public function __construct(
        private AlFalaqConfiguration $configuration,
        private CoordinatesFactory $coordinates,
    ) {}

    /** @param  Coordinates|array<int, mixed>|null  $coordinates */
    public function qibla(Coordinates|array|null $coordinates = null, ?string $model = null): QiblaResult
    {
        return $this->calculator($model)->calculate($this->observer($coordinates));
    }

    /** @param  Coordinates|array<int, mixed>|null  $coordinates */
    public function qiblaWithMetadata(
        Coordinates|array|null $coordinates = null,
        ?string $model = null,
    ): QiblaCalculationOutcome {
        return $this->calculator($model)->calculateWithMetadata($this->observer($coordinates));
    }

    private function calculator(?string $model): QiblaCalculator
    {
        $model ??= $this->configuration->qiblaModel();

        return match ($model) {
            'spherical' => QiblaCalculator::default(),
            'wgs84' => QiblaCalculator::wgs84(),
            default => throw new ValidationException(sprintf('Invalid qibla model: %s.', $model)),
        };
    }

    /** @param  Coordinates|array<int, mixed>|null  $coordinates */
    private function observer(Coordinates|array|null $coordinates): Coordinates
    {
        return $this->coordinates->requireCoordinates($coordinates, $this->configuration->coordinates());
    }
}
