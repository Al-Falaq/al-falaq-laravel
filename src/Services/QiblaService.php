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

/** Resolves Qibla bearing and distance using the configured or requested model. */
final readonly class QiblaService
{
    public function __construct(
        private AlFalaqConfiguration $configuration,
        private CoordinatesFactory $coordinates,
        private QiblaCalculator $defaultCalculator,
    ) {}

    /**
     * Compute the Qibla result for an observer.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     */
    public function qibla(Coordinates|array|null $coordinates = null, ?string $model = null): QiblaResult
    {
        return $this->calculator($model)->calculate($this->observer($coordinates));
    }

    /**
     * Compute the Qibla result with opt-in provenance.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     */
    public function qiblaWithMetadata(
        Coordinates|array|null $coordinates = null,
        ?string $model = null,
    ): QiblaCalculationOutcome {
        return $this->calculator($model)->calculateWithMetadata($this->observer($coordinates));
    }

    private function calculator(?string $model): QiblaCalculator
    {
        $configured = $this->configuration->qiblaModel();
        $model ??= $configured;

        // The configured path uses the container binding so applications can
        // override it; an explicit per-call model stays self-contained.
        if ($model === $configured) {
            return $this->defaultCalculator;
        }

        return match ($model) {
            'spherical' => QiblaCalculator::default(),
            'wgs84' => QiblaCalculator::wgs84(),
            default => throw new ValidationException(sprintf('Invalid alfalaq.qibla: %s.', $model)),
        };
    }

    /**
     * Resolve the observer location from the call or config.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     */
    private function observer(Coordinates|array|null $coordinates): Coordinates
    {
        return $this->coordinates->requireCoordinates($coordinates, $this->configuration->coordinates());
    }
}
