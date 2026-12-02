<?php

declare(strict_types=1);

namespace Tvdt\Tests\Integration\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Tvdt\Entity\Candidate;
use Tvdt\Entity\Quiz;
use Tvdt\Entity\Season;
use Tvdt\Entity\User;

abstract class AbstractControllerWebTestCase extends WebTestCase
{
    protected KernelBrowser $client;

    /** Resolved on every access: a request can leave the client with a new container and entity manager. */
    protected EntityManagerInterface $entityManager {
        get => self::getContainer()->get(EntityManagerInterface::class);
    }

    protected function setUp(): void
    {
        $this->client = self::createClient();
        // Symfony's Request::create() defaults to an English Accept-Language header when none is set,
        // which would otherwise flip every anonymous request to English via set_locale_from_accept_language.
        // Tests that specifically exercise browser-language detection can override this per-request.
        $this->client->setServerParameter('HTTP_ACCEPT_LANGUAGE', 'nl');
    }

    protected function tearDown(): void
    {
        try {
            $this->assertLastPageHasTitle();
        } catch (\Throwable $throwable) {
            parent::tearDown(); // still shut the kernel down when the title check fails
            throw $throwable;
        }

        parent::tearDown();
    }

    /** Sanity check: every full HTML page the test last rendered must set a page title (public quiz pages deliberately don't). */
    private function assertLastPageHasTitle(): void
    {
        try {
            $response = $this->client->getInternalResponse();
        } catch (\BadMethodCallException) {
            return; // test made no request
        }

        if (200 === $response->getStatusCode() && str_contains($response->getContent(), '<title>') && !str_contains($response->getContent(), 'data-controller="fullscreen"')) {
            $title = $this->client->getCrawler()->filter('title')->text();
            $this->assertDoesNotMatchRegularExpression('/^Tijd voor de test/', mb_trim($title), 'Page has no page_title block.');
        }
    }

    protected function getUserByEmail(string $email): User
    {
        $user = $this->entityManager->getRepository(User::class)->findOneBy(['email' => $email]);
        $this->assertInstanceOf(User::class, $user);

        return $user;
    }

    protected function loginAs(string $email): void
    {
        $this->client->loginUser($this->getUserByEmail($email));
    }

    /** Quiz names are only unique per season (see Quiz's UniqueConstraint), so this is scoped by season code. */
    protected function getQuizByName(string $name, string $seasonCode = 'krtek'): Quiz
    {
        $quiz = $this->entityManager->getRepository(Quiz::class)->findOneBy(['name' => $name, 'season' => $this->getSeasonByCode($seasonCode)]);
        $this->assertInstanceOf(Quiz::class, $quiz);

        return $quiz;
    }

    /** Candidate names are only unique per season (see Candidate's UniqueConstraint), so this is scoped by season code. */
    protected function getCandidate(string $name, string $seasonCode = 'krtek'): Candidate
    {
        $candidate = $this->entityManager->getRepository(Candidate::class)->findOneBy(['name' => $name, 'season' => $this->getSeasonByCode($seasonCode)]);
        $this->assertInstanceOf(Candidate::class, $candidate);

        return $candidate;
    }

    protected function getSeasonByCode(string $seasonCode): Season
    {
        $season = $this->entityManager->getRepository(Season::class)->findOneBy(['seasonCode' => $seasonCode]);
        $this->assertInstanceOf(Season::class, $season);

        return $season;
    }

    /** GETs $url and extracts the CSRF token from a form whose action contains $formActionContains. */
    protected function getCsrfTokenFromPage(string $url, string $formActionContains, string $tokenFieldName = '_token'): string
    {
        $crawler = $this->client->request(Request::METHOD_GET, $url);
        self::assertResponseIsSuccessful();

        return $this->getCsrfTokenFromCrawler($crawler, $formActionContains, $tokenFieldName);
    }

    /** Extracts the CSRF token from a form on the page already loaded in the client. */
    protected function getCsrfTokenFromCurrentPage(string $formActionContains, string $tokenFieldName = '_token'): string
    {
        return $this->getCsrfTokenFromCrawler($this->client->getCrawler(), $formActionContains, $tokenFieldName);
    }

    /** GETs $url and extracts the CSRF token input, regardless of which form it belongs to. */
    protected function getTokenFromPage(string $url, string $tokenFieldName = '_token'): string
    {
        $crawler = $this->client->request(Request::METHOD_GET, $url);
        self::assertResponseIsSuccessful();

        $input = $crawler->filter(\sprintf('input[name="%s"]', $tokenFieldName));
        $this->assertGreaterThan(0, $input->count(), \sprintf('No input named "%s" found on the page', $tokenFieldName));

        return (string) $input->first()->attr('value');
    }

    private function getCsrfTokenFromCrawler(Crawler $crawler, string $formActionContains, string $tokenFieldName): string
    {
        $input = $crawler->filter(\sprintf('form[action*="%s"] input[name="%s"]', $formActionContains, $tokenFieldName));
        $this->assertGreaterThan(0, $input->count(), \sprintf('No form found with action containing "%s"', $formActionContains));

        return (string) $input->first()->attr('value');
    }
}
