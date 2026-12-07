<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Services;

use AlFalaq\AlFalaq\SharedKernel\Exceptions\ValidationException;
use AlFalaq\AlFalaq\SharedKernel\ValueObjects\CivilDate;
use AlFalaq\Laravel\Contracts\AlFalaqConfiguration;
use AlFalaq\Laravel\Contracts\Clock;

final readonly class CivilDateResolver
{
    public function __construct(
        private AlFalaqConfiguration $configuration,
        private Clock $clock,
    ) {}

    public function resolve(\DateTimeInterface|string|CivilDate|null $date, ?\DateTimeZone $zone = null): CivilDate
    {
        if ($date instanceof CivilDate) {
            return $date;
        }

        $zone ??= $this->configuration->timezone();

        if ($date instanceof \DateTimeInterface) {
            return CivilDate::fromDateTime(\DateTimeImmutable::createFromInterface($date));
        }

        if (is_string($date)) {
            try {
                return CivilDate::fromDateTime(new \DateTimeImmutable($date, $zone));
            } catch (\Exception) {
                throw new ValidationException(sprintf('Invalid alfalaq.date: %s.', $date));
            }
        }

        return CivilDate::fromDateTime($this->clock->nowUtc()->setTimezone($zone));
    }
}
