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
 * Reads the injected Clock only when the caller omits the date. Strings must
 * carry an absolute calendar date; relative expressions are rejected so PHP's
 * system clock is never consulted.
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

        if (is_string($date)) {
            $value = trim($date);

            if (preg_match('/[[:cntrl:]]/', $date) === 1
                || preg_match('~^(\d{4})-(\d{1,2})-(\d{1,2})(?:[ T]\d{1,2}:\d{2}(?::\d{2}(?:\.\d+)?)?(?:\s*(?:Z|[+-]\d{2}:?\d{2}))?)?$~', $value, $matches) !== 1
                || ! checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1])) {
                throw new ValidationException(sprintf(
                    'Invalid alfalaq.date: %s. Provide an absolute YYYY-MM-DD date.',
                    self::safe($value),
                ));
            }

            try {
                // An absolute string fixes its own wall-clock date; the parsing
                // zone cannot change it, so the configured zone is not read.
                $instant = new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
            } catch (\Exception) {
                throw new ValidationException(sprintf('Invalid alfalaq.date: %s.', self::safe($value)));
            }

            return CivilDate::fromDateTime($instant);
        }

        return CivilDate::fromDateTime($this->clock->nowUtc()->setTimezone(
            $zone ?? $this->configuration->timezone(),
        ));
    }

    /** Strip control characters so untrusted values cannot forge log lines. */
    private static function safe(string $value): string
    {
        return (string) preg_replace('/[[:cntrl:]]/', '', $value);
    }
}
