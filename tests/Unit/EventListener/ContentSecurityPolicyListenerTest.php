<?php

declare(strict_types=1);

namespace Tvdt\Tests\Unit\EventListener;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Tvdt\EventListener\ContentSecurityPolicyListener;

#[CoversClass(ContentSecurityPolicyListener::class)]
final class ContentSecurityPolicyListenerTest extends TestCase
{
    public function testHeaderAllowsOnlyTheNonceTheTemplateGot(): void
    {
        $requestStack = new RequestStack([$request = new Request()]);

        $listener = new ContentSecurityPolicyListener($requestStack, null);

        $nonce = $listener->nonce();

        $this->assertSame($nonce, $listener->nonce());

        $policy = $this->policyFor($listener, $request);
        $this->assertStringContainsString("default-src 'self'", $policy);
        $this->assertStringContainsString(\sprintf("script-src 'self' 'nonce-%s';", $nonce), $policy);
        $this->assertStringContainsString("frame-ancestors 'none'", $policy);
    }

    /** @return iterable<string, array{?string, string}> */
    public static function dsnProvider(): iterable
    {
        yield 'configured DSN' => ['https://key@o1.ingest.example.org/2', "connect-src 'self' https://o1.ingest.example.org;"];
        yield 'DSN with a port' => ['https://key@sentry.example.org:8443/2', "connect-src 'self' https://sentry.example.org:8443;"];
        yield 'no DSN, local Spotlight sidecar' => [null, "connect-src 'self' http://localhost:8969;"];
    }

    #[DataProvider('dsnProvider')]
    public function testBrowserMayReportToSentry(?string $dsn, string $expected): void
    {
        $listener = new ContentSecurityPolicyListener(new RequestStack(), $dsn);

        $this->assertStringContainsString($expected, $this->policyFor($listener, new Request()));
    }

    private function policyFor(ContentSecurityPolicyListener $listener, Request $request): string
    {
        $response = new Response();
        $listener->onResponse(new ResponseEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST, $response));

        return (string) $response->headers->get('Content-Security-Policy');
    }
}
