<?php

declare(strict_types=1);

namespace Tvdt\Tests\Unit\Log;

use Monolog\Level;
use Monolog\LogRecord;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;
use Tvdt\Log\RedactTokensProcessor;

#[CoversClass(RedactTokensProcessor::class)]
final class RedactTokensProcessorTest extends TestCase
{
    public function testRedactsResetTokenAndSignature(): void
    {
        // Shape of the RouterListener "Matched route" record
        $record = new LogRecord(new DateTimeImmutable(), 'request', Level::Info, 'Matched route "{route}".', [
            'route' => 'tvdt_reset_password',
            'route_parameters' => ['_route' => 'tvdt_reset_password', 'token' => 's3cret'],
            'request_uri' => 'https://localhost/reset-password/reset/s3cret',
            'method' => 'GET',
        ]);

        $redacted = new RedactTokensProcessor()($record);

        $this->assertStringNotContainsString('s3cret', serialize($redacted->context));
        $this->assertSame('GET', $redacted->context['method']);

        $signed = new RedactTokensProcessor()($record->with(message: 'GET /verify/email?expires=1&signature=s3cret&token=s3cret'));

        $this->assertSame('GET /verify/email?expires=1&signature=REDACTED&token=REDACTED', $signed->message);
    }
}
