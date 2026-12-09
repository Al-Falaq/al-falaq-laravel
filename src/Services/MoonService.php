<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Services;

use AlFalaq\AlFalaq\Moon\Services\CrescentCalculator;
use AlFalaq\AlFalaq\Moon\ValueObjects\CrescentEvaluationOutcome;
use AlFalaq\AlFalaq\Moon\ValueObjects\CrescentGeometry;
use AlFalaq\AlFalaq\Moon\ValueObjects\CrescentGeometryOutcome;
use AlFalaq\AlFalaq\Moon\ValueObjects\CrescentVerdict;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Laravel\Contracts\AlFalaqConfiguration;
use AlFalaq\Laravel\Factories\CoordinatesFactory;

/** Sunset crescent geometry and criterion verdicts, delegated to core. */
final readonly class MoonService
{
    public function __construct(
        private AlFalaqConfiguration $configuration,
        private CoordinatesFactory $coordinates,
        private CivilDateResolver $dates,
        private CrescentCalculator $calculator,
    ) {}

    /**
     * Resolve sun/moon geometry at local sunset.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     */
    public function crescentGeometry(
        Coordinates|array|null $coordinates = null,
        \DateTimeInterface|string|CivilDate|null $date = null,
        ?\DateTimeZone $zone = null,
    ): CrescentGeometry {
        return $this->calculator->atSunset($this->observer($coordinates), $this->date($date, $zone));
    }

    /**
     * Resolve the four criterion verdicts at local sunset.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     * @return array<string, CrescentVerdict>
     */
    public function crescentVerdicts(
        Coordinates|array|null $coordinates = null,
        \DateTimeInterface|string|CivilDate|null $date = null,
        ?\DateTimeZone $zone = null,
    ): array {
        return $this->calculator->evaluate($this->observer($coordinates), $this->date($date, $zone));
    }

    /**
     * Resolve sunset geometry with opt-in provenance.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     */
    public function crescentGeometryWithMetadata(
        Coordinates|array|null $coordinates = null,
        \DateTimeInterface|string|CivilDate|null $date = null,
        ?\DateTimeZone $zone = null,
    ): CrescentGeometryOutcome {
        return $this->calculator->atSunsetWithMetadata($this->observer($coordinates), $this->date($date, $zone));
    }

    /**
     * Resolve geometry and all four verdicts with opt-in provenance.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     */
    public function crescentEvaluationWithMetadata(
        Coordinates|array|null $coordinates = null,
        \DateTimeInterface|string|CivilDate|null $date = null,
        ?\DateTimeZone $zone = null,
    ): CrescentEvaluationOutcome {
        return $this->calculator->evaluateWithMetadata($this->observer($coordinates), $this->date($date, $zone));
    }

    /** @param  Coordinates|array<int, mixed>|null  $coordinates */
    private function observer(Coordinates|array|null $coordinates): Coordinates
    {
        return $this->coordinates->requireCoordinates(
            $coordinates,
            $coordinates === null ? $this->configuration->coordinates() : null,
        );
    }

    private function date(\DateTimeInterface|string|CivilDate|null $date, ?\DateTimeZone $zone): CivilDate
    {
        return $this->dates->resolve($date, $zone);
    }
}
