<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Services;

use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\Laravel\Contracts\AlFalaqConfiguration;
use AlFalaq\Laravel\Contracts\Clock;

/**
 * Normalises edge date inputs into a core CivilDate.
 *
 * Reads the injected Clock only when the caller omits the date; relative or
 * empty strings are rejected so PHP's system clock is never consulted.
 */
final readonly class CivilDateResolver
{
    public function __construct(
        private AlFalaqConfiguration $configuration,
        private Clock $clock,
    ) {}

    /** Resolve the civil date for a calculation. */
    public function resolve(\DateTimeInterface|string|CivilDate|null $date, ?\DateTimeZone $zone = null): CivilDate
    {
        if ($date instanceof CivilDate) {
            return $date;
        }

        if ($date instanceof \DateTimeInterface) {
            return CivilDate::fromDateTime(\DateTimeImmutable::createFromInterface($date));
        }

        $zone ??= $this->configuration->timezone();

        if (is_string($date)) {
            $value = trim($date);

            if ($value === '' || preg_match('/\b(today|tomorrow|yesterday|now|noon|midnight)\b/i', $value) === 1) {
                throw new ValidationException(sprintf(
                    'Invalid alfalaq.date: %s. Relative dates are not supported; omit the date to resolve today from the Clock.',
                    $date,
                ));
            }

            try {
                $instant = new \DateTimeImmutable($date, $zone);
            } catch (\Exception) {
                throw new ValidationException(sprintf('Invalid alfalaq.date: %s.', $date));
            }

            // PHP silently rolls invalid calendar dates into the next month.
            if (preg_match('/^(\d{4}-\d{2}-\d{2})(?:[ T].*)?$/', $date, $matches) === 1
                && $instant->format('Y-m-d') !== $matches[1]) {
                throw new ValidationException(sprintf('Invalid alfalaq.date: %s.', $date));
            }

            return CivilDate::fromDateTime($instant);
        }

        return CivilDate::fromDateTime($this->clock->nowUtc()->setTimezone($zone));
    }
}
