<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests\Doubles;

use Psr\Log\AbstractLogger;

final class RecordingLogger extends AbstractLogger
{
    /** @var list<mixed> */
    public array $levels = [];

    /**
     * @param  mixed  $level
     * @param  array<string, mixed>  $context
     */
    public function log($level, string|\Stringable $message, array $context = []): void
    {
        $this->levels[] = $level;
    }
}
