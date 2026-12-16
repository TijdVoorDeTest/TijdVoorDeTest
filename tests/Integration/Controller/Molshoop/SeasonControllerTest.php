<?php

declare(strict_types=1);

namespace Tvdt\Tests\Integration\Controller\Molshoop;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer;
use PHPUnit\Framework\Attributes\CoversClass;
use Safe\DateTimeImmutable;
use Symfony\Component\HttpFoundation\Request;
use Tvdt\Controller\Molshoop\SeasonController;
use Tvdt\Entity\Candidate;
use Tvdt\Entity\Elimination;
use Tvdt\Entity\EliminationScreenView;
use Tvdt\Entity\Quiz;
use Tvdt\Entity\Season;
use Tvdt\Enum\ScreenColour;
use Tvdt\Tests\Integration\Controller\AbstractControllerWebTestCase;

use function Safe\file_put_contents;
use function Safe\ob_get_clean;
use function Safe\ob_start;
use function Safe\unlink;

#[CoversClass(SeasonController::class)]
final class SeasonControllerTest extends AbstractControllerWebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->loginAs('krtek-admin@example.org');
    }

    public function testSettingsFormPersistsLanguage(): void
    {
        $crawler = $this->client->request(Request::METHOD_GET, '/molshoop/season/krtek/settings');
        $form = $crawler->filter('form[name="settings_form"]')->form([
            'settings_form[locale]' => 'en',
        ]);
        $this->client->submit($form);

        self::assertResponseRedirects('/molshoop/season/krtek/settings');
        $this->entityManager->clear();

        $this->assertSame('en', $this->getSeasonByCode('krtek')->settings?->locale);
    }

    public function testRegenerateSeasonCodeChangesTheCode(): void
    {
        $oldCode = 'krtek';
        $token = $this->getCsrfTokenFromPage(\sprintf('/molshoop/season/%s/settings', $oldCode), '/regenerate-code');

        $this->client->request(Request::METHOD_POST, \sprintf('/molshoop/season/%s/settings/regenerate-code', $oldCode), [
            '_token' => $token,
        ]);

        self::assertResponseRedirects();
        $this->entityManager->clear();

        $this->assertNotInstanceOf(Season::class, $this->entityManager->getRepository(Season::class)->findOneBy(['seasonCode' => $oldCode]));

        $location = (string) $this->client->getResponse()->headers->get('Location');
        $this->assertMatchesRegularExpression('#^/molshoop/season/[a-z]{5}/settings$#', $location);
    }

    public function testRegenerateSeasonCodeIsDeniedForNonOwner(): void
    {
        $token = $this->getCsrfTokenFromPage('/molshoop/season/krtek/settings', '/regenerate-code');

        $this->loginAs('test@example.org');

        $this->client->request(Request::METHOD_POST, '/molshoop/season/krtek/settings/regenerate-code', [
            '_token' => $token,
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testRenameCandidate(): void
    {
        $candidate = $this->getCandidate('Tom');
        $token = $this->getCsrfTokenFromPage('/molshoop/season/krtek/candidates', \sprintf('/candidate/%s/rename', $candidate->id));

        $this->client->request(Request::METHOD_POST, \sprintf('/molshoop/season/krtek/candidate/%s/rename', $candidate->id), [
            '_token' => $token,
            'name' => 'Tommy',
        ]);

        self::assertResponseRedirects('/molshoop/season/krtek/candidates');
        $this->entityManager->clear();

        $renamed = $this->entityManager->getRepository(Candidate::class)->find($candidate->id);
        $this->assertInstanceOf(Candidate::class, $renamed);
        $this->assertSame('Tommy', $renamed->name);
    }

    public function testRenameCandidateToExistingNameShowsError(): void
    {
        $candidate = $this->getCandidate('Tom');
        $token = $this->getCsrfTokenFromPage('/molshoop/season/krtek/candidates', \sprintf('/candidate/%s/rename', $candidate->id));

        $this->client->request(Request::METHOD_POST, \sprintf('/molshoop/season/krtek/candidate/%s/rename', $candidate->id), [
            '_token' => $token,
            'name' => 'Claudia',
        ]);

        self::assertResponseRedirects('/molshoop/season/krtek/candidates');
        $this->entityManager->clear();

        $unchanged = $this->entityManager->getRepository(Candidate::class)->find($candidate->id);
        $this->assertInstanceOf(Candidate::class, $unchanged);
        $this->assertSame('Tom', $unchanged->name);
    }

    public function testDeleteCandidate(): void
    {
        $candidate = $this->getCandidate('Tom');
        $candidateId = $candidate->id;
        $token = $this->getCsrfTokenFromPage('/molshoop/season/krtek/candidates', \sprintf('/candidate/%s/delete', $candidate->id));

        $this->client->request(Request::METHOD_POST, \sprintf('/molshoop/season/krtek/candidate/%s/delete', $candidate->id), [
            '_token' => $token,
        ]);

        self::assertResponseRedirects('/molshoop/season/krtek/candidates');
        $this->entityManager->clear();

        $this->assertNotInstanceOf(Candidate::class, $this->entityManager->getRepository(Candidate::class)->find($candidateId));
    }

    public function testDeleteCandidateCascadesEliminationScreenViews(): void
    {
        $candidate = $this->getCandidate('Tom');
        $candidateId = $candidate->id;
        $quiz = $this->entityManager->getRepository(Quiz::class)->findOneBy(['name' => 'Quiz 1']);
        $this->assertInstanceOf(Quiz::class, $quiz);

        $elimination = new Elimination($quiz);
        $elimination->data = ['Tom' => ScreenColour::Green->value];

        $screenView = new EliminationScreenView($elimination, $candidate, ScreenColour::Green);

        $this->entityManager->persist($elimination);
        $this->entityManager->persist($screenView);
        $this->entityManager->flush();

        $screenViewId = $screenView->id;

        $token = $this->getCsrfTokenFromPage('/molshoop/season/krtek/candidates', \sprintf('/candidate/%s/delete', $candidate->id));

        $this->client->request(Request::METHOD_POST, \sprintf('/molshoop/season/krtek/candidate/%s/delete', $candidate->id), [
            '_token' => $token,
        ]);

        self::assertResponseRedirects('/molshoop/season/krtek/candidates');
        $this->entityManager->clear();

        $this->assertNotInstanceOf(Candidate::class, $this->entityManager->getRepository(Candidate::class)->find($candidateId));
        $this->assertNotInstanceOf(EliminationScreenView::class, $this->entityManager->getRepository(EliminationScreenView::class)->find($screenViewId));
    }

    public function testAddCandidates(): void
    {
        $this->client->request(Request::METHOD_GET, '/molshoop/season/krtek/add-candidate');
        $form = $this->client->getCrawler()->filter('form[name="add_candidates_form"]')->form([
            'add_candidates_form[candidates]' => "Nora\nPiet",
        ]);
        $this->client->submit($form);

        self::assertResponseRedirects('/molshoop/season/krtek/candidates');
        $this->entityManager->clear();

        $season = $this->entityManager->getRepository(Season::class)->findOneBy(['seasonCode' => 'krtek']);
        $this->assertInstanceOf(Season::class, $season);
        $names = array_map(static fn (Candidate $candidate): string => $candidate->name, $season->candidates->toArray());
        $this->assertContains('Nora', $names);
        $this->assertContains('Piet', $names);
    }

    public function testAddCandidatesViaTurboFrameReturnsEmptyFrame(): void
    {
        $this->client->xmlHttpRequest(Request::METHOD_GET, '/molshoop/season/krtek/add-candidate', server: ['HTTP_TURBO-FRAME' => 'add-candidates-modal-frame']);
        $form = $this->client->getCrawler()->filter('form[name="add_candidates_form"]')->form([
            'add_candidates_form[candidates]' => 'Sanne',
        ]);
        $this->client->submit($form, [], ['HTTP_TURBO-FRAME' => 'add-candidates-modal-frame']);

        self::assertResponseIsSuccessful();
        $this->assertStringContainsString('<turbo-frame id="add-candidates-modal-frame"></turbo-frame>', (string) $this->client->getResponse()->getContent());
        $this->entityManager->clear();

        $season = $this->entityManager->getRepository(Season::class)->findOneBy(['seasonCode' => 'krtek']);
        $this->assertInstanceOf(Season::class, $season);
        $names = array_map(static fn (Candidate $candidate): string => $candidate->name, $season->candidates->toArray());
        $this->assertContains('Sanne', $names);
    }

    public function testAddCandidatesFormPostsToItsOwnRouteWhenEmbeddedInAModal(): void
    {
        // An empty action resolves to the page the modal sits on (the candidates tab) in a real browser, so it must be explicit.
        $this->client->xmlHttpRequest(Request::METHOD_GET, '/molshoop/season/krtek/add-candidate', server: ['HTTP_TURBO-FRAME' => 'add-candidates-modal-frame']);

        self::assertSelectorExists('form[name="add_candidates_form"][action="/molshoop/season/krtek/add-candidate"]');
    }

    public function testRenameCandidateIsDeniedForNonOwner(): void
    {
        $candidate = $this->getCandidate('Tom');
        $token = $this->getCsrfTokenFromPage('/molshoop/season/krtek/candidates', \sprintf('/candidate/%s/rename', $candidate->id));

        $this->loginAs('test@example.org');

        $this->client->request(Request::METHOD_POST, \sprintf('/molshoop/season/krtek/candidate/%s/rename', $candidate->id), [
            '_token' => $token,
            'name' => 'Tommy',
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testAddOwnerByEmailGrantsOwnership(): void
    {
        $token = $this->getCsrfTokenFromPage('/molshoop/season/krtek/settings', '/add-owner');

        $this->client->request(Request::METHOD_POST, '/molshoop/season/krtek/settings/add-owner', [
            '_token' => $token,
            'email' => 'test@example.org',
        ]);

        self::assertResponseRedirects('/molshoop/season/krtek/settings');
        $this->entityManager->clear();

        $newOwner = $this->getUserByEmail('test@example.org');
        $season = $this->getSeasonByCode('krtek');
        $this->assertTrue($season->isOwner($newOwner));
    }

    public function testAddOwnerWithUnknownEmailShowsWarningAndDoesNotChangeOwners(): void
    {
        $ownerCountBefore = $this->getSeasonByCode('krtek')->owners->count();

        $token = $this->getCsrfTokenFromPage('/molshoop/season/krtek/settings', '/add-owner');

        $this->client->request(Request::METHOD_POST, '/molshoop/season/krtek/settings/add-owner', [
            '_token' => $token,
            'email' => 'nobody@example.org',
        ]);

        self::assertResponseRedirects('/molshoop/season/krtek/settings');
        $this->entityManager->clear();

        $this->assertCount($ownerCountBefore, $this->getSeasonByCode('krtek')->owners);
    }

    public function testAddOwnerIsDeniedForNonOwner(): void
    {
        $token = $this->getCsrfTokenFromPage('/molshoop/season/krtek/settings', '/add-owner');

        $this->loginAs('test@example.org');

        $this->client->request(Request::METHOD_POST, '/molshoop/season/krtek/settings/add-owner', [
            '_token' => $token,
            'email' => 'test@example.org',
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testRemoveOwnerRemovesOwnership(): void
    {
        $user2 = $this->getUserByEmail('user2@example.org');
        $token = $this->getCsrfTokenFromPage('/molshoop/season/krtek/settings', \sprintf('/owner/%s/remove', $user2->id));

        $this->client->request(Request::METHOD_POST, \sprintf('/molshoop/season/krtek/settings/owner/%s/remove', $user2->id), [
            '_token' => $token,
        ]);

        self::assertResponseRedirects('/molshoop/season/krtek/settings');
        $this->entityManager->clear();

        $user2 = $this->getUserByEmail('user2@example.org');
        $this->assertFalse($this->getSeasonByCode('krtek')->isOwner($user2));
    }

    public function testRemoveOwnerOfNonMemberDoesNothing(): void
    {
        $nonMember = $this->getUserByEmail('test@example.org');
        $this->assertFalse($this->getSeasonByCode('krtek')->isOwner($nonMember));
        $ownerCountBefore = $this->getSeasonByCode('krtek')->owners->count();

        // The CSRF token for 'remove_season_owner' isn't tied to a specific owner id, so it's
        // safe to fetch it from an existing owner's remove form and reuse it against $nonMember.
        $user2 = $this->getUserByEmail('user2@example.org');
        $token = $this->getCsrfTokenFromPage('/molshoop/season/krtek/settings', \sprintf('/owner/%s/remove', $user2->id));

        $this->client->request(Request::METHOD_POST, \sprintf('/molshoop/season/krtek/settings/owner/%s/remove', $nonMember->id), [
            '_token' => $token,
        ]);

        self::assertResponseRedirects('/molshoop/season/krtek/settings');
        $this->entityManager->clear();

        $this->assertCount($ownerCountBefore, $this->getSeasonByCode('krtek')->owners);
    }

    public function testRemoveOwnerIsBlockedWhenItWouldLeaveNoOwners(): void
    {
        $this->loginAs('sole-owner@example.org');
        $soleOwner = $this->getUserByEmail('sole-owner@example.org');

        $token = $this->getCsrfTokenFromPage('/molshoop/season/doomd/settings', \sprintf('/owner/%s/remove', $soleOwner->id));

        $this->client->request(Request::METHOD_POST, \sprintf('/molshoop/season/doomd/settings/owner/%s/remove', $soleOwner->id), [
            '_token' => $token,
        ]);

        self::assertResponseRedirects('/molshoop/season/doomd/settings');
        $this->entityManager->clear();

        $soleOwner = $this->getUserByEmail('sole-owner@example.org');
        $this->assertTrue($this->getSeasonByCode('doomd')->isOwner($soleOwner));
    }

    public function testLeaveSeasonRemovesOwnershipAndRedirectsToIndex(): void
    {
        $krtekAdmin = $this->getUserByEmail('krtek-admin@example.org');

        $token = $this->getCsrfTokenFromPage('/molshoop/season/krtek/settings', \sprintf('/owner/%s/remove', $krtekAdmin->id));

        $this->client->request(Request::METHOD_POST, \sprintf('/molshoop/season/krtek/settings/owner/%s/remove', $krtekAdmin->id), [
            '_token' => $token,
        ]);

        self::assertResponseRedirects('/molshoop/');
        $this->entityManager->clear();

        $krtekAdmin = $this->getUserByEmail('krtek-admin@example.org');
        $this->assertFalse($this->getSeasonByCode('krtek')->isOwner($krtekAdmin));
    }

    public function testDeleteSeasonWithCorrectConfirmationSoftDeletesSeason(): void
    {
        $seasonId = $this->getSeasonByCode('krtek')->id;
        $token = $this->getCsrfTokenFromPage('/molshoop/season/krtek/settings', '/settings/delete');

        $this->client->request(Request::METHOD_POST, '/molshoop/season/krtek/settings/delete', [
            '_token' => $token,
            'confirmation' => 'verwijderen',
        ]);

        self::assertResponseRedirects('/molshoop/');
        $this->entityManager->clear();

        // Filtered lookups must no longer see it...
        $this->assertNotInstanceOf(Season::class, $this->entityManager->getRepository(Season::class)->find($seasonId));

        // ...but the row itself must still exist with deletedAt set — a soft delete, not a hard one.
        $connection = $this->entityManager->getConnection();
        $this->assertSame(
            1,
            (int) $connection->fetchOne('select count(*) from season where id = ? and deleted_at is not null', [$seasonId->toString()]),
        );
    }

    public function testDeleteSeasonAcceptsTheEnglishConfirmationWord(): void
    {
        $seasonId = $this->getSeasonByCode('krtek')->id;
        $token = $this->getCsrfTokenFromPage('/molshoop/season/krtek/settings', '/settings/delete');

        $this->client->request(Request::METHOD_POST, '/molshoop/season/krtek/settings/delete', [
            '_token' => $token,
            'confirmation' => 'delete',
        ]);

        self::assertResponseRedirects('/molshoop/');
        $this->entityManager->clear();

        $this->assertNotInstanceOf(Season::class, $this->entityManager->getRepository(Season::class)->find($seasonId));
    }

    public function testDeleteSeasonWithWrongConfirmationKeepsSeason(): void
    {
        $seasonId = $this->getSeasonByCode('krtek')->id;
        $token = $this->getCsrfTokenFromPage('/molshoop/season/krtek/settings', '/settings/delete');

        $this->client->request(Request::METHOD_POST, '/molshoop/season/krtek/settings/delete', [
            '_token' => $token,
            'confirmation' => 'wrong',
        ]);

        self::assertResponseRedirects('/molshoop/season/krtek/settings');
        $this->entityManager->clear();

        $this->assertInstanceOf(Season::class, $this->entityManager->getRepository(Season::class)->find($seasonId));
    }

    public function testDeleteSeasonIsDeniedForNonOwner(): void
    {
        $token = $this->getCsrfTokenFromPage('/molshoop/season/krtek/settings', '/settings/delete');

        $this->loginAs('test@example.org');

        $this->client->request(Request::METHOD_POST, '/molshoop/season/krtek/settings/delete', [
            '_token' => $token,
            'confirmation' => 'verwijderen',
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testAddQuizWithInvalidBooleanShowsErrorAndDoesNotPersist(): void
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setCellValue('A1', 'Question');
        $sheet->setCellValue('B1', 'Answer 1');
        $sheet->setCellValue('C1', 'Correct');
        $sheet->setCellValue('A2', 'Who is de Mol?');
        $sheet->setCellValue('B2', 'Alice');
        $sheet->setCellValueExplicit('C2', 'onwar', DataType::TYPE_STRING);

        $path = sys_get_temp_dir().\DIRECTORY_SEPARATOR.uniqid('tvdt_test_', more_entropy: true).'.xlsx';
        ob_start();
        new Writer\Xlsx($spreadsheet)->save('php://output');
        file_put_contents($path, ob_get_clean());

        $this->client->request(Request::METHOD_GET, '/molshoop/season/krtek/add-quiz');
        $form = $this->client->getCrawler()->filter('form[name="upload_quiz_form"]')->form([
            'upload_quiz_form[name]' => 'Broken quiz',
            'upload_quiz_form[sheet]' => $path,
        ]);
        $this->client->submit($form);

        unlink($path);

        self::assertResponseRedirects('/molshoop/season/krtek/add-quiz');
        $this->client->followRedirect();
        $this->assertStringContainsString('onwar', (string) $this->client->getResponse()->getContent());

        $this->entityManager->clear();
        $this->assertNotInstanceOf(Quiz::class, $this->entityManager->getRepository(Quiz::class)->findOneBy(['name' => 'Broken quiz']));
    }

    public function testDeleteModalNamesTheRestoreLocationAndThirtyDays(): void
    {
        $this->client->request(Request::METHOD_GET, '/molshoop/season/krtek/settings');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#deleteSeasonModal .modal-body', '30 dagen');
        self::assertSelectorTextContains('#deleteSeasonModal .modal-body', 'verwijderde seizoenen');
    }

    public function testDeleteModalPlaceholdersAreFilledInEnglish(): void
    {
        // English has no catalog, so untranslated ids go through Symfony's plain strtr formatter,
        // which only replaces placeholder keys written with their braces.
        $this->getUserByEmail('krtek-admin@example.org')->locale = 'en';
        $this->entityManager->flush();

        $this->client->request(Request::METHOD_GET, '/molshoop/season/krtek/settings');

        self::assertSelectorTextContains('#deleteSeasonModal .modal-body', 'restore it for 30 days');
        self::assertSelectorTextContains('#deleteSeasonModal .modal-body', 'Type delete to confirm');
        self::assertSelectorTextNotContains('#deleteSeasonModal .modal-body', '{');
    }

    public function testOwnerCanRestoreTheirSoftDeletedSeason(): void
    {
        $this->softDeleteSeason('krtek');
        $token = $this->getCsrfTokenFromPage('/molshoop/settings', '/molshoop/season/krtek/restore');

        $this->client->request(Request::METHOD_POST, '/molshoop/season/krtek/restore', ['_token' => $token]);

        self::assertResponseRedirects('/molshoop/settings');
        $this->entityManager->clear();

        $season = $this->getSeasonByCode('krtek');
        $this->assertNotInstanceOf(\DateTimeInterface::class, $season->getDeletedAt());
    }

    public function testAdminCanRestoreAnotherUsersSeasonAndLandsOnTheAdminTab(): void
    {
        $this->softDeleteSeason('krtek');
        $this->loginAs('admin@example.org');
        $token = $this->getCsrfTokenFromPage('/admin/seasons/deleted', '/molshoop/season/krtek/restore');

        $this->client->request(Request::METHOD_POST, '/molshoop/season/krtek/restore', ['_token' => $token, 'from' => 'admin']);

        self::assertResponseRedirects('/admin/seasons/deleted');
        $this->entityManager->clear();
        $this->assertNotInstanceOf(\DateTimeInterface::class, $this->getSeasonByCode('krtek')->getDeletedAt());
    }

    public function testRestoreIsDeniedForNonOwner(): void
    {
        $this->softDeleteSeason('krtek');
        $token = $this->getCsrfTokenFromPage('/molshoop/settings', '/molshoop/season/krtek/restore');

        $this->loginAs('test@example.org');
        $this->client->request(Request::METHOD_POST, '/molshoop/season/krtek/restore', ['_token' => $token]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testRestoreWithInvalidCsrfTokenIsRejected(): void
    {
        $this->softDeleteSeason('krtek');
        $this->client->request(Request::METHOD_GET, '/molshoop/settings');

        $this->client->request(Request::METHOD_POST, '/molshoop/season/krtek/restore', ['_token' => 'nope']);

        self::assertResponseStatusCodeSame(403);
        $this->entityManager->clear();
        $this->assertSame(1, (int) $this->entityManager->getConnection()->fetchOne("select count(*) from season where season_code = 'krtek' and deleted_at is not null"));
    }

    public function testRestoreOfAnActiveOrUnknownSeasonIsNotFound(): void
    {
        $this->softDeleteSeason('krtek');
        $token = $this->getCsrfTokenFromPage('/molshoop/settings', '/molshoop/season/krtek/restore');

        // bbbbb exists but is not deleted, zzzzz does not exist at all.
        $this->client->request(Request::METHOD_POST, '/molshoop/season/bbbbb/restore', ['_token' => $token]);
        self::assertResponseStatusCodeSame(404);

        $this->client->request(Request::METHOD_POST, '/molshoop/season/zzzzz/restore', ['_token' => $token]);
        self::assertResponseStatusCodeSame(404);
    }

    private function softDeleteSeason(string $seasonCode): void
    {
        $this->getSeasonByCode($seasonCode)->setDeletedAt(new DateTimeImmutable());
        $this->entityManager->flush();
        $this->entityManager->clear();
    }
}
