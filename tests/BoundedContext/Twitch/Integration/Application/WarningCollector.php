<?php

declare(strict_types=1);

namespace App\Tests\BoundedContext\Twitch\Integration\Application;

use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;
use Stringable;

/**
 * Keeps the warnings, with their context interpolated.
 */
class WarningCollector extends AbstractLogger
{
    /** @var list<string> */
    public array $warnings = [];

    /**
     * @param array<string, mixed> $context
     */
    public function log($level, string|Stringable $message, array $context = []): void
    {
        if ($level === LogLevel::WARNING) {
            $this->warnings[] = $message . ' ' . json_encode($context);
        }
    }
}
