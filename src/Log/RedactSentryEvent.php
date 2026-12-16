<?php

declare(strict_types=1);

namespace Tvdt\Log;

use Sentry\Event;

final readonly class RedactSentryEvent
{
    public function __construct(private RedactTokensProcessor $redactor) {}

    public function __invoke(Event $event): Event
    {
        $request = $event->getRequest();
        array_walk_recursive($request, function (mixed &$value): void {
            if (\is_string($value)) {
                $value = $this->redactor->redact($value);
            }
        });
        $event->setRequest($request);

        return $event;
    }
}
