<?php

declare(strict_types=1);

namespace Tvdt\Controller;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
final class PrivacyController extends AbstractController
{
    public function __construct(
        #[Autowire(env: 'bool:OFFICIAL_INSTANCE')]
        private readonly bool $officialInstance,
    ) {}

    #[Route('/privacy', name: 'tvdt_privacy', methods: ['GET'])]
    public function __invoke(): Response
    {
        // The statement names the operator of the official instance, so other installs have none.
        if (!$this->officialInstance) {
            throw new NotFoundHttpException();
        }

        return $this->render('privacy/index.html.twig');
    }
}
