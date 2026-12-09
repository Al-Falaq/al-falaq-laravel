<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests\Doubles;

use Carbon\CarbonImmutable;

/** Records whether a CarbonImmutable object was passed through to core. */
final class RecordingCarbonImmutable extends CarbonImmutable
{
    public int $formatCalls = 0;

    public function format(string $format): string
    {
        $this->formatCalls++;

        return parent::format($format);
    }
}
