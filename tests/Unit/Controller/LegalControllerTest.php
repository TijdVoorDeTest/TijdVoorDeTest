<?php

declare(strict_types=1);

namespace Tvdt\Tests\Unit\Controller;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tvdt\Controller\LegalController;

#[CoversClass(LegalController::class)]
final class LegalControllerTest extends TestCase
{
    #[DataProvider('pages')]
    public function testNotFoundOnSelfHostedInstance(string $method): void
    {
        $this->expectException(NotFoundHttpException::class);

        new LegalController(false)->{$method}();
    }

    /** @return iterable<string, array{string}> */
    public static function pages(): iterable
    {
        yield 'privacy' => ['privacy'];
        yield 'terms' => ['terms'];
    }
}
