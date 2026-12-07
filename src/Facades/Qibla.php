<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Facades;

use AlFalaq\AlFalaq\Qibla\ValueObjects\QiblaCalculationOutcome;
use AlFalaq\AlFalaq\Qibla\ValueObjects\QiblaResult;
use AlFalaq\Laravel\Services\QiblaService;
use Illuminate\Support\Facades\Facade;

/**
 * Thin front door to the focused Qibla service.
 *
 * @method static QiblaResult qibla(\AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates|array<int, mixed>|null $coordinates = null, ?string $model = null)
 * @method static QiblaCalculationOutcome qiblaWithMetadata(\AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates|array<int, mixed>|null $coordinates = null, ?string $model = null)
 *
 * @see QiblaService
 */
final class Qibla extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return QiblaService::class;
    }
}
