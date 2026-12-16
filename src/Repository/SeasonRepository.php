<?php

declare(strict_types=1);

namespace Tvdt\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;
use Gedmo\SoftDeleteable\SoftDeleteableListener;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Tvdt\Entity\BankQuestion;
use Tvdt\Entity\Elimination;
use Tvdt\Entity\GivenAnswer;
use Tvdt\Entity\QuizCandidate;
use Tvdt\Entity\Season;
use Tvdt\Entity\User;
use Tvdt\Helpers\SoftDeleteableFilter;

/** @extends ServiceEntityRepository<Season> */
class SeasonRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Season::class);
    }

    public function findOneBySeasonCode(string $seasonCode): ?Season
    {
        return $this->getEntityManager()->createQuery(<<<DQL
            select s from Tvdt\Entity\Season s
            where s.seasonCode = :seasonCode
            DQL)
            ->setParameter('seasonCode', $seasonCode)
            ->setMaxResults(1)
            ->getOneOrNullResult();
    }

    /** @return list<Season> Returns an array of Season objects */
    public function getSeasonsForUser(User $user): array
    {
        return $this->getEntityManager()->createQuery(<<<DQL
            select s from Tvdt\Entity\Season s where :user member of s.owners order by s.name
            DQL
        )->setParameter('user', $user)->getResult();
    }

    /** The user's soft-deleted seasons, most recently deleted first.
     *
     * @return list<Season>
     */
    public function findSoftDeletedForUser(User $user): array
    {
        $em = $this->getEntityManager();

        /* @var list<Season> */
        return SoftDeleteableFilter::withDisabled($em, static fn (): array => $em->createQuery(<<<DQL
            select s from Tvdt\Entity\Season s
            where :user member of s.owners and s.deletedAt is not null
            order by s.deletedAt desc
            DQL
        )->setParameter('user', $user)->getResult());
    }

    /** Every soft-deleted season, most recently deleted first, with $owners already initialized
     * (in a separate follow-up query, see findAllForAdminOverview()) so the admin tab doesn't
     * lazy-load them per row.
     *
     * @return list<Season>
     */
    public function findAllSoftDeleted(): array
    {
        $em = $this->getEntityManager();

        /* @var list<Season> */
        return SoftDeleteableFilter::withDisabled($em, function (): array {
            /** @var list<Season> $seasons */
            $seasons = $this->createQueryBuilder('s')
                ->where('s.deletedAt is not null')
                ->orderBy('s.deletedAt', \SortDirection::Descending)
                ->getQuery()
                ->getResult();

            if ([] !== $seasons) {
                $this->createQueryBuilder('s')
                    ->select('partial s.{id}', 'o')
                    ->leftJoin('s.owners', 'o')
                    ->where('s.deletedAt is not null')
                    ->getQuery()
                    ->getResult();
            }

            return $seasons;
        });
    }

    public function findOneSoftDeletedBySeasonCode(string $seasonCode): ?Season
    {
        $season = SoftDeleteableFilter::withDisabled($this->getEntityManager(), fn (): ?Season => $this->findOneBySeasonCode($seasonCode));

        return $season instanceof Season && $season->isDeleted() ? $season : null;
    }

    /** @return list<Season> */
    public function findSoftDeletedOlderThan(\DateTimeInterface $threshold): array
    {
        $em = $this->getEntityManager();

        /* @var list<Season> */
        return SoftDeleteableFilter::withDisabled($em, static fn (): array => $em->createQuery(<<<DQL
            select s from Tvdt\Entity\Season s
            where s.deletedAt < :threshold
            order by s.deletedAt
            DQL
        )->setParameter('threshold', $threshold)->getResult());
    }

    /** Every season, with $owners, $quizzes, and $activeQuiz already initialized so the admin
     * overview's per-season owners/quiz-count/active-quiz columns don't trigger a lazy-loading
     * query per row. $owners and $quizzes are hydrated in separate follow-up queries rather than
     * joined together with the main query, to avoid the cartesian-product row explosion that
     * occurs when joining multiple collections at once (see BankQuestionRepository::findBySeason()).
     *
     * @return list<Season>
     */
    public function findAllForAdminOverview(): array
    {
        /** @var list<Season> $seasons */
        $seasons = $this->createQueryBuilder('s')
            ->leftJoin('s.activeQuiz', 'aq')
            ->addSelect('aq')
            ->orderBy('s.name', \SortDirection::Ascending)
            ->getQuery()
            ->getResult();

        if ([] === $seasons) {
            return [];
        }

        $this->createQueryBuilder('s')
            ->select('partial s.{id}', 'o')
            ->leftJoin('s.owners', 'o')
            ->getQuery()
            ->getResult();

        $this->createQueryBuilder('s')
            ->select('partial s.{id}', 'q')
            ->leftJoin('s.quizzes', 'q')
            ->getQuery()
            ->getResult();

        return $seasons;
    }

    /** Clears deletedAt under a row lock, so it cannot interleave with deleteIfStillExpired().
     *
     * @return bool false when the season is no longer soft-deleted (restored already, or purged meanwhile)
     */
    public function restore(Season $season): bool
    {
        $em = $this->getEntityManager();

        return SoftDeleteableFilter::withDisabled($em, fn (): bool => $em->wrapInTransaction(function () use ($em, $season): bool {
            if (!$this->lockAndRefresh($em, $season) || !$season->isDeleted()) {
                return false;
            }

            $season->setDeletedAt();
            $em->flush();

            return true;
        }));
    }

    /** Purges the season only if, under a row lock, it is still soft-deleted before $threshold, so a
     * season restored after the caller selected it is never deleted.
     *
     * @return bool whether the season was purged
     */
    public function deleteIfStillExpired(Season $season, \DateTimeInterface $threshold): bool
    {
        $em = $this->getEntityManager();

        return SoftDeleteableFilter::withDisabled($em, fn (): bool => $em->wrapInTransaction(function () use ($em, $season, $threshold): bool {
            if (!$this->lockAndRefresh($em, $season) || !$season->isDeleted()) {
                return false;
            }

            $deletedAt = $season->getDeletedAt();
            if (!$deletedAt instanceof \DateTimeInterface || $deletedAt >= $threshold) {
                return false;
            }

            $this->deleteSeason($season);

            return true;
        }));
    }

    /** Reloads the season with a write lock; false when its row is gone. (EntityManager::refresh()
     * doesn't signal a vanished row, so this uses a locking query that refreshes the managed entity.).
     */
    private function lockAndRefresh(EntityManagerInterface $em, Season $season): bool
    {
        return null !== $em->createQuery('select s from Tvdt\Entity\Season s where s.id = :id')
            ->setParameter('id', $season->id, UuidType::NAME)
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->setHint(Query::HINT_REFRESH, true)
            ->getOneOrNullResult();
    }

    /** Permanently deletes the season and every row tied to it — including the season itself,
     * which is Gedmo\SoftDeleteable and would otherwise only get its deletedAt set. Used as the
     * single-season entry point for permanent purges (currently exercised directly by
     * SeasonRepositoryTest; UserRepository::deleteUser() calls scheduleForRemoval() per season
     * itself so it can batch several seasons' purges into one flush). Never used for the season
     * settings page's own "delete season" action, which soft-deletes instead (see
     * SeasonController::deleteSeason()). */
    public function deleteSeason(Season $season): void
    {
        $em = $this->getEntityManager();
        $em->wrapInTransaction(function () use ($em, $season): void {
            $bankQuestionIds = $this->scheduleForRemoval($em, $season);
            $this->flushAndPurgeBankQuestionAuditLog($em, $bankQuestionIds);
        });
    }

    /**
     * Purges Gedmo\SoftDeleteable rows and schedules $season for removal, without flushing — lets
     * a caller batch several seasons' removal into one flush (see UserRepository::deleteUser()).
     * $season itself is also Gedmo\SoftDeleteable, so the caller must flush via
     * flushAndPurgeBankQuestionAuditLog() below, or this permanent deletion becomes just another
     * soft-delete (setting deletedAt) instead.
     *
     * @return list<string> the season's BankQuestion ids, to purge their audit log once flushed
     */
    public function scheduleForRemoval(EntityManagerInterface $em, Season $season): array
    {
        $this->purgeSoftDeletableData($em, $season);
        $bankQuestionIds = $this->bankQuestionIds($season);
        $em->remove($season);

        return $bankQuestionIds;
    }

    /**
     * Flushes (with Gedmo\SoftDeleteableListener temporarily detached, see
     * flushWithoutSoftDeleteListener() below) and then purges the given BankQuestions' audit log
     * — combined into one method so the flush-then-purge ordering can't be gotten backwards by a
     * caller: Gedmo\Loggable writes its own "removed" log entry as part of the flush, so purging
     * first would just leave that final row behind.
     *
     * @param list<string> $bankQuestionIds
     */
    public function flushAndPurgeBankQuestionAuditLog(EntityManagerInterface $em, array $bankQuestionIds): void
    {
        $this->flushWithoutSoftDeleteListener($em);
        $this->purgeBankQuestionAuditLog($em, $bankQuestionIds);
    }

    /**
     * Flushes with Gedmo\SoftDeleteableListener temporarily detached, so a Season scheduled for
     * removal (via scheduleForRemoval() above) is actually deleted instead of merely getting its
     * deletedAt set. This also sidesteps a second Gedmo quirk: its listener calls persist() on
     * each soft-deleted entity to record the timestamp, and persist() cascades into any
     * cascade:['persist'] association — Season's Quiz/Candidate/BankQuestion/QuestionLabel — which
     * silently *cancels* their own cascaded deletion within the same flush. Detaching the listener
     * for this one flush restores the plain cascade-delete behavior all of this already relied on
     * before Season became SoftDeleteable.
     */
    private function flushWithoutSoftDeleteListener(EntityManagerInterface $em): void
    {
        $eventManager = $em->getEventManager();
        $listeners = array_filter(
            $eventManager->getListeners('onFlush'),
            static fn (object $listener): bool => $listener instanceof SoftDeleteableListener,
        );

        foreach ($listeners as $listener) {
            $eventManager->removeEventListener('onFlush', $listener);
        }

        try {
            $em->flush();
        } finally {
            foreach ($listeners as $listener) {
                $eventManager->addEventListener('onFlush', $listener);
            }
        }
    }

    /**
     * QuizCandidate, GivenAnswer, and Elimination are Gedmo\SoftDeleteable, so cascading their
     * removal through the season/quiz/candidate relations only sets deletedAt — it never removes
     * the row. That leaves personal data behind indefinitely and, since Candidate/Answer are hard
     * deleted via orphanRemoval, it also breaks their foreign keys and rolls back the whole
     * deletion. Bulk DQL deletes bypass the Gedmo listener and physically remove these rows first.
     */
    private function purgeSoftDeletableData(EntityManagerInterface $em, Season $season): void
    {
        foreach ([QuizCandidate::class, GivenAnswer::class, Elimination::class] as $class) {
            $em->createQuery(<<<DQL
                delete from {$class} e
                where e.quiz in (select q from Tvdt\Entity\Quiz q where q.season = :season)
                DQL)
                ->setParameter('season', $season)
                ->execute();
        }
    }

    /** @return list<string> */
    private function bankQuestionIds(Season $season): array
    {
        return array_values(array_map(
            static fn (BankQuestion $bankQuestion): string => $bankQuestion->id->toString(),
            $season->bankQuestions->toArray(),
        ));
    }

    /**
     * Gedmo\Loggable audit rows (ext_log_entries) aren't foreign-keyed to the entity they log —
     * object_id is a plain string — so removing a BankQuestion never cleans up its history, and
     * the editor's username/email would otherwise remain in those rows forever.
     *
     * @param list<string> $bankQuestionIds
     */
    private function purgeBankQuestionAuditLog(EntityManagerInterface $em, array $bankQuestionIds): void
    {
        if ([] === $bankQuestionIds) {
            return;
        }

        $em->createQuery(<<<'DQL'
            delete from Tvdt\Entity\LogEntry l
            where l.objectClass = :class and l.objectId in (:ids)
            DQL)
            ->setParameter('class', BankQuestion::class)
            ->setParameter('ids', $bankQuestionIds)
            ->execute();
    }
}
