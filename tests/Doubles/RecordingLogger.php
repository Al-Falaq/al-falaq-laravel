<?php

declare(strict_types=1);

namespace AlFalaq\Laravel\Tests\Doubles;

use Psr\Log\AbstractLogger;

final class RecordingLogger extends AbstractLogger
{
    /** @var list<mixed> */
    public array $levels = [];

    /** @var list<string> */
    public array $messages = [];

    /** @var list<array<string, mixed>> */
    public array $contexts = [];

    public bool $failOnLog = false;

    /**
     * @param  mixed  $level
     * @param  array<string, mixed>  $context
     */
    public function log($level, string|\Stringable $message, array $context = []): void
    {
        $this->levels[] = $level;
        $this->messages[] = (string) $message;
        $this->contexts[] = $context;

        if ($this->failOnLog) {
            throw new \RuntimeException('logger down');
        }
    }
}
