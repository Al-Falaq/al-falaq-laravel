<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Services;

use AlFalaq\AlFalaq\Hijri\Contracts\HijriCalendar;
use AlFalaq\AlFalaq\Hijri\Contracts\OffsetStore;
use AlFalaq\AlFalaq\Hijri\Services\GregorianToHijriConverter;
use AlFalaq\AlFalaq\Hijri\ValueObjects\HijriCalculationOutcome;
use AlFalaq\AlFalaq\Hijri\ValueObjects\HijriDate;
use AlFalaq\AlFalaq\Prayer\ValueObjects\CalculationParameters;
use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\Coordinates;
use AlFalaq\Laravel\Contracts\AlFalaqConfiguration;
use AlFalaq\Laravel\Factories\CalculationParametersFactory;
use AlFalaq\Laravel\Factories\CoordinatesFactory;

/** Instant → Hijri date, delegated to core with edge-only key/instant parsing. */
final readonly class HijriService
{
    public function __construct(
        private AlFalaqConfiguration $configuration,
        private CalendarRegistry $calendars,
        private CalculationParametersFactory $parameters,
        private CoordinatesFactory $coordinates,
        private GregorianToHijriConverter $converter,
    ) {}

    /**
     * Convert one instant into a Hijri date.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     * @param  CalculationParameters|array<string, mixed>|null  $parameters
     */
    public function hijri(
        \DateTimeInterface|string $instant,
        string|HijriCalendar|null $calendar = null,
        Coordinates|array|null $coordinates = null,
        CalculationParameters|array|null $parameters = null,
        bool $sunset = false,
        ?OffsetStore $offsets = null,
        ?\DateTimeZone $zone = null,
    ): HijriDate {
        return $this->converter->convert(
            $this->instant($instant, $zone),
            $this->calendar($calendar),
            $this->observer($coordinates),
            $this->parameters($parameters),
            $sunset,
            $offsets,
        );
    }

    /**
     * Convert one instant into a Hijri date with opt-in provenance.
     *
     * @param  Coordinates|array<int, mixed>|null  $coordinates
     * @param  CalculationParameters|array<string, mixed>|null  $parameters
     */
    public function hijriWithMetadata(
        \DateTimeInterface|string $instant,
        string|HijriCalendar|null $calendar = null,
        Coordinates|array|null $coordinates = null,
        CalculationParameters|array|null $parameters = null,
        bool $sunset = false,
        ?OffsetStore $offsets = null,
        ?\DateTimeZone $zone = null,
    ): HijriCalculationOutcome {
        return $this->converter->convertWithMetadata(
            $this->instant($instant, $zone),
            $this->calendar($calendar),
            $this->observer($coordinates),
            $this->parameters($parameters),
            $sunset,
            $offsets,
        );
    }

    private function calendar(string|HijriCalendar|null $calendar): HijriCalendar
    {
        return $calendar instanceof HijriCalendar
            ? $calendar
            : $this->calendars->resolve($calendar ?? $this->configuration->calendarKey());
    }

    /** @param  Coordinates|array<int, mixed>|null  $coordinates */
    private function observer(Coordinates|array|null $coordinates): ?Coordinates
    {
        // No config fallback: core decides what sunset: true requires.
        return $this->coordinates->from($coordinates);
    }

    /** @param  CalculationParameters|array<string, mixed>|null  $parameters */
    private function parameters(CalculationParameters|array|null $parameters): ?CalculationParameters
    {
        if ($parameters === null) {
            return null;
        }

        return $parameters instanceof CalculationParameters
            ? $parameters
            : $this->parameters->from($parameters);
    }

    private function instant(\DateTimeInterface|string $instant, ?\DateTimeZone $zone): \DateTimeImmutable
    {
        if ($instant instanceof \DateTimeImmutable) {
            return $instant;
        }

        if ($instant instanceof \DateTimeInterface) {
            // createFromInterface() preserves the instant's own zone.
            return \DateTimeImmutable::createFromInterface($instant);
        }

        $value = trim($instant);

        if (preg_match('/[[:cntrl:]]/', $instant) === 1
            || preg_match('~^(\d{4})-(\d{1,2})-(\d{1,2})(?:[ T]\d{1,2}:\d{2}(?::\d{2}(?:\.\d+)?)?(?:\s*(?:Z|[+-]\d{2}:?\d{2}))?)?$~', $value, $matches) !== 1
            || ! checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1])) {
            throw new ValidationException(sprintf(
                'Invalid alfalaq.instant: %s. Provide an absolute YYYY-MM-DD date.',
                self::safe($value),
            ));
        }

        try {
            return new \DateTimeImmutable($value, $zone ?? $this->configuration->timezone());
        } catch (\Exception) {
            throw new ValidationException(sprintf('Invalid alfalaq.instant: %s.', self::safe($value)));
        }
    }

    /** Strip control characters so untrusted values cannot forge log lines. */
    private static function safe(string $value): string
    {
        return (string) preg_replace('/[[:cntrl:]]/', '', $value);
    }
}
