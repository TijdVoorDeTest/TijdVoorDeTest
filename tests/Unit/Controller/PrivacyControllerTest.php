<?php

declare(strict_types=1);

namespace Tvdt\Tests\Unit\Controller;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tvdt\Controller\PrivacyController;

#[CoversClass(PrivacyController::class)]
final class PrivacyControllerTest extends TestCase
{
    public function testNotFoundOnSelfHostedInstance(): void
    {
        $this->expectException(NotFoundHttpException::class);

        new PrivacyController(false)();
    }
}
