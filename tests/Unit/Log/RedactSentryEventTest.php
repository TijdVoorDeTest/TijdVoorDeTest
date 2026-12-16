<?php

declare(strict_types=1);

namespace Tvdt\Tests\Unit\Log;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Sentry\Event;
use Tvdt\Log\RedactSentryEvent;
use Tvdt\Log\RedactTokensProcessor;

#[CoversClass(RedactSentryEvent::class)]
final class RedactSentryEventTest extends TestCase
{
    public function testRedactsTheRequestDataTheSdkCollects(): void
    {
        $event = Event::createEvent();
        $event->setRequest([
            'url' => 'https://localhost/reset-password/reset/s3cret',
            'query_string' => 'signature=s3cret&expires=1',
            'headers' => ['Referer' => ['https://localhost/verify/email?token=s3cret'], 'Host' => ['localhost']],
            'method' => 'GET',
        ]);

        $request = new RedactSentryEvent(new RedactTokensProcessor())($event)->getRequest();

        $this->assertStringNotContainsString('s3cret', serialize($request));
        $this->assertSame(['localhost'], $request['headers']['Host']);
        $this->assertSame('GET', $request['method']);
    }
}
