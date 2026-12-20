<?php

declare(strict_types=1);

namespace Tvdt\Tests\Integration\Controller;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Request;
use Tvdt\Controller\LegalController;

#[CoversClass(LegalController::class)]
final class LegalControllerTest extends AbstractControllerWebTestCase
{
    #[DataProvider('pages')]
    public function testPagesArePublic(string $path): void
    {
        $this->client->request(Request::METHOD_GET, $path);

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('h1');
    }

    /** @return iterable<string, array{string}> */
    public static function pages(): iterable
    {
        yield 'privacy' => ['/privacy'];
        yield 'terms' => ['/terms'];
    }
}
