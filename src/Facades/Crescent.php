<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Facades;

use AlFalaq\AlFalaq\Moon\ValueObjects\CrescentEvaluationOutcome;
use AlFalaq\AlFalaq\Moon\ValueObjects\CrescentGeometry;
use AlFalaq\AlFalaq\Moon\ValueObjects\CrescentGeometryOutcome;
use AlFalaq\AlFalaq\Moon\ValueObjects\CrescentVerdict;
use AlFalaq\Laravel\Services\MoonService;
use Illuminate\Support\Facades\Facade;

/**
 * Thin front door to sunset geometry and criterion verdicts.
 *
 * @method static CrescentGeometry crescentGeometry(\AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates|array<int, mixed>|null $coordinates = null, \DateTimeInterface|string|\AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate|null $date = null, ?\DateTimeZone $zone = null)
 * @method static array<string, CrescentVerdict> crescentVerdicts(\AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates|array<int, mixed>|null $coordinates = null, \DateTimeInterface|string|\AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate|null $date = null, ?\DateTimeZone $zone = null)
 * @method static CrescentGeometryOutcome crescentGeometryWithMetadata(\AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates|array<int, mixed>|null $coordinates = null, \DateTimeInterface|string|\AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate|null $date = null, ?\DateTimeZone $zone = null)
 * @method static CrescentEvaluationOutcome crescentEvaluationWithMetadata(\AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates|array<int, mixed>|null $coordinates = null, \DateTimeInterface|string|\AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate|null $date = null, ?\DateTimeZone $zone = null)
 *
 * @see MoonService
 */
final class Crescent extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return MoonService::class;
    }
}
