<?php

declare(strict_types=1);

namespace Tvdt\Controller;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/** The terms and privacy statement name the operator of the official instance, so other installs have none. */
#[AsController]
final class LegalController extends AbstractController
{
    public function __construct(
        #[Autowire(env: 'bool:OFFICIAL_INSTANCE')]
        private readonly bool $officialInstance,
    ) {}

    #[Route('/privacy', name: 'tvdt_privacy', methods: ['GET'])]
    public function privacy(): Response
    {
        return $this->page('privacy/index.html.twig');
    }

    #[Route('/terms', name: 'tvdt_terms', methods: ['GET'])]
    public function terms(): Response
    {
        return $this->page('terms/index.html.twig');
    }

    private function page(string $template): Response
    {
        if (!$this->officialInstance) {
            throw new NotFoundHttpException();
        }

        return $this->render($template);
    }
}
