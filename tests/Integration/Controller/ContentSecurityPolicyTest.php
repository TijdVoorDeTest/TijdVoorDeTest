<?php

declare(strict_types=1);

namespace Tvdt\Tests\Integration\Controller;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;

/** A script without the header's nonce is blocked by the browser, which would kill all JavaScript. */
#[CoversNothing]
final class ContentSecurityPolicyTest extends AbstractControllerWebTestCase
{
    /** @return iterable<string, array{string}> */
    public static function pageProvider(): iterable
    {
        yield 'molshoop layout' => ['/login'];
        yield 'quiz layout' => ['/krtek'];
    }

    #[DataProvider('pageProvider')]
    public function testEveryScriptCarriesTheNonceFromTheHeader(string $url): void
    {
        $crawler = $this->client->request(Request::METHOD_GET, $url);
        self::assertResponseIsSuccessful();

        $policy = (string) $this->client->getResponse()->headers->get('Content-Security-Policy');
        $scripts = $crawler->filter('script');
        $this->assertGreaterThan(0, $scripts->count());

        foreach ($scripts->extract(['nonce']) as $nonce) {
            $this->assertNotSame('', $nonce);
            $this->assertStringContainsString(\sprintf("'nonce-%s'", $nonce), $policy);
        }
    }
}
