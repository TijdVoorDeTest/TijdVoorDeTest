<?php

declare(strict_types=1);

namespace Tvdt\Tests\Integration\Controller;

use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\HttpFoundation\Request;
use Tvdt\Controller\PrivacyController;

#[CoversClass(PrivacyController::class)]
final class PrivacyControllerTest extends AbstractControllerWebTestCase
{
    public function testPrivacyStatementIsPublic(): void
    {
        $this->client->request(Request::METHOD_GET, '/privacy');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('h1');
    }
}
