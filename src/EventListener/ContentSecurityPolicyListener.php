<?php

declare(strict_types=1);

namespace Tvdt\EventListener;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Twig\Attribute\AsTwigFunction;

use function Safe\parse_url;

/** Lives here rather than in the Caddyfile because inline scripts (the importmap) need a nonce per request. */
final readonly class ContentSecurityPolicyListener
{
    private const string NONCE_ATTRIBUTE = '_csp_nonce';

    public function __construct(
        private RequestStack $requestStack,
        #[Autowire(env: 'default::SENTRY_DSN')]
        private ?string $sentryDsn,
    ) {}

    #[AsTwigFunction('csp_nonce')]
    public function nonce(): string
    {
        $request = $this->requestStack->getMainRequest();

        return $request instanceof Request ? $this->nonceFor($request) : '';
    }

    #[AsEventListener(event: KernelEvents::RESPONSE)]
    public function onResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $event->getResponse()->headers->set('Content-Security-Policy', implode('; ', [
            "default-src 'self'",
            \sprintf("script-src 'self' 'nonce-%s'", $this->nonceFor($event->getRequest())),
            // No nonce here: it would make browsers ignore 'unsafe-inline', which style attributes,
            // Turbo's progress bar and the Sentry feedback widget need.
            "style-src 'self' 'unsafe-inline'",
            // https: for images in the GitHub release notes, data: for Bootstrap's SVG icons
            "img-src 'self' https: data: blob:",
            "font-src 'self'",
            \sprintf("connect-src 'self' %s", $this->sentryOrigin()),
            "worker-src 'self' blob:",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]));
    }

    private function nonceFor(Request $request): string
    {
        if (!$request->attributes->has(self::NONCE_ATTRIBUTE)) {
            $request->attributes->set(self::NONCE_ATTRIBUTE, bin2hex(random_bytes(16)));
        }

        return (string) $request->attributes->get(self::NONCE_ATTRIBUTE);
    }

    /** Without a DSN the browser SDK reports to the local Spotlight sidecar, see assets/sentry.ts. */
    private function sentryOrigin(): string
    {
        if (null === $this->sentryDsn || '' === $this->sentryDsn) {
            return 'http://localhost:8969';
        }

        $parts = parse_url($this->sentryDsn);

        $port = isset($parts['port']) ? ':'.$parts['port'] : '';

        return \sprintf('%s://%s%s', $parts['scheme'] ?? 'https', $parts['host'] ?? '', $port);
    }
}
