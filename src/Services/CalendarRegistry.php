<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Services;

use AlFalaq\AlFalaq\Hijri\Contracts\HijriCalendar;
use AlFalaq\AlFalaq\Hijri\Enums\MabimsCountry;
use AlFalaq\AlFalaq\Hijri\Strategies\MabimsCalendar;
use AlFalaq\AlFalaq\Hijri\Strategies\TabularCalendar;
use AlFalaq\AlFalaq\Hijri\Strategies\UmmAlQuraCalendar;
use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;

/** Resolves §8.3 calendar keys to core HijriCalendar strategies. */
final readonly class CalendarRegistry
{
    /** Resolve one calendar key; unknown keys are rejected, never defaulted. */
    public function resolve(string $key): HijriCalendar
    {
        return match ($key) {
            'tabular' => new TabularCalendar,
            'uqu' => new UmmAlQuraCalendar,
            default => $this->mabims($key),
        };
    }

    private function mabims(string $key): HijriCalendar
    {
        if (! str_starts_with($key, 'mabims:')) {
            throw new ValidationException(sprintf('Invalid alfalaq.calendar: %s.', $key));
        }

        $country = MabimsCountry::tryFrom(strtoupper(substr($key, 7)))
            ?? throw new ValidationException(sprintf('Invalid alfalaq.calendar: %s.', $key));

        return new MabimsCalendar($country);
    }
}
