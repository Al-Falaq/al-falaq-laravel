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
use Illuminate\Contracts\Container\Container;

/** Resolves Qibla bearing and distance using the configured or requested model. */
final readonly class QiblaService
{
    public function __construct(
        private AlFalaqConfiguration $configuration,
        private CoordinatesFactory $coordinates,
        private Container $app,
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
        // An omitted model uses the configured binding, so applications can
        // override it. An explicit model is self-contained and never reads
        // configuration, even when it happens to equal the configured value.
        if ($model === null) {
            return $this->app->make(QiblaCalculator::class);
        }

        return match ($model) {
            'spherical' => QiblaCalculator::default(),
            'wgs84' => QiblaCalculator::wgs84(),
            default => throw new ValidationException(sprintf('Invalid alfalaq.qibla: %s.', self::safe($model))),
        };
    }

    /**
     * Resolve the observer location from the call or, only when omitted, config.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     */
    private function observer(Coordinates|array|null $coordinates): Coordinates
    {
        return $this->coordinates->requireCoordinates(
            $coordinates,
            $coordinates === null ? $this->configuration->coordinates() : null,
        );
    }

    /** Strip control characters so untrusted values cannot forge log lines. */
    private static function safe(string $value): string
    {
        return (string) preg_replace('/[[:cntrl:]]/', '', $value);
    }
}
