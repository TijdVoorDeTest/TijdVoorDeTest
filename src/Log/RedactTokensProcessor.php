<?php

declare(strict_types=1);

namespace Tvdt\Log;

use Monolog\Attribute\AsMonologProcessor;
use Monolog\LogRecord;

use function Safe\preg_replace;

/**
 * Keeps password reset tokens and email verification signatures out of the logs, as the Caddyfile does for
 * access logs. The router logs both the URL and the route parameters of every matched request.
 */
#[AsMonologProcessor]
final class RedactTokensProcessor
{
    public function __invoke(LogRecord $record): LogRecord
    {
        $context = $record->context;

        if (isset($context['route_parameters']['token'])) {
            $context['route_parameters']['token'] = 'REDACTED';
        }

        return $record->with(
            message: $this->redact($record->message),
            context: array_map(fn (mixed $value): mixed => \is_string($value) ? $this->redact($value) : $value, $context),
        );
    }

    public function redact(string $value): string
    {
        return preg_replace(
            ['#(/reset-password/reset/)[^?\s"]+#', '#((?:^|[?&])(?:signature|token)=)[^&\s"]*#'],
            '$1REDACTED',
            $value,
        );
    }
}
