<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests\Doubles;

/** Records whether core received this exact instant rather than a copy. */
final class RecordingDateTime extends \DateTimeImmutable
{
    public int $formatCalls = 0;

    public function format(string $format): string
    {
        $this->formatCalls++;

        return parent::format($format);
    }
}
