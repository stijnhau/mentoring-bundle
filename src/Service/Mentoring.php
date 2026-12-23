<?php

declare(strict_types=1);

namespace Stijnhau\MentoringBundle\Service;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Stijnhau\MentoringBundle\Exception\MentoringException;
use Stijnhau\MentoringBundle\Exception\Refusal;
use Stijnhau\MentoringBundle\MentoringGameInterface;
use Stijnhau\MentoringBundle\MentoringRules;
use Stijnhau\MentoringBundle\Model\AbstractMentorship;
use Stijnhau\MentoringBundle\Model\MentoringUserInterface;
use Stijnhau\MentoringBundle\Model\MentorshipChange;
use Stijnhau\MentoringBundle\Model\MentorshipStatus;

/**
 * Everything that happens to a mentorship. A pair starts with a request the
 * mentor accepts (request(), accept()) or is matched at once (match()), and
 * lasts until the mentee reaches the last milestone or either stops.
 *
 * Against abuse: milestones cost real playing time; only a newcomer below the
 * first milestone gets a mentor, and never again once a milestone was paid;
 * a mentor can be limited to earning from so many mentees; and the game can
 * refuse a pair (mayPair()).
 *
 * Every method flushes. Each change is made in a transaction that locks the
 * players involved, so two clicks at once can't get past a limit.
 */
final readonly class Mentoring
{
    /** @param class-string<AbstractMentorship> $class */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private Mentorships $mentorships,
        private MentoringGameInterface $game,
        private MentoringRules $rules,
        private ClockInterface $clock,
        private string $class,
        private ?string $scopeField,
    ) {
    }

    /**
     * Offers to mentor newcomers. In a game with scopes the minimum isn't
     * checked here but when they're asked, as it differs per scope.
     *
     * @throws MentoringException
     */
    public function volunteer(MentoringUserInterface $user, ?string $pitch = null): void
    {
        if (null === $this->scopeField && $this->game->progressOf($user, null) < $this->rules->mentorMinimum) {
            throw new MentoringException(Refusal::NotExperienced, ['%minimum%' => $this->rules->mentorMinimum]);
        }

        $pitch = trim((string) preg_replace('/\s+/u', ' ', (string) $pitch));
        if (mb_strlen($pitch) > $this->rules->pitchMaxLength) {
            throw new MentoringException(Refusal::PitchTooLong, ['%max%' => $this->rules->pitchMaxLength]);
        }

        $user->openAsMentor('' === $pitch ? null : $pitch);
        $this->entityManager->flush();
    }

    /** Stops taking on newcomers. Open requests are declined; current mentees stay. */
    public function stopVolunteering(MentoringUserInterface $user): void
    {
        $this->locked([$user], function () use ($user): null {
            $user->closeAsMentor();
            foreach ($this->mentorships->ofMentor($user, MentorshipStatus::Requested) as $request) {
                $this->close($request, MentorshipStatus::Declined, MentorshipChange::Declined, $user);
            }

            return null;
        });
    }

    /** Why this player can't ask for a mentor now; null when they can. */
    public function whyNotAsk(MentoringUserInterface $mentee, ?object $scope = null): ?MentoringException
    {
        return match (true) {
            null !== $this->mentorships->activeFor($mentee, $scope) => new MentoringException(Refusal::AlreadyMentored),
            $this->game->progressOf($mentee, $scope) >= $this->rules->newcomerBelow,
            $this->mentorships->hasPaid($mentee, $this->rules->milestones[0], $scope) => new MentoringException(Refusal::NotANewcomer, ['%below%' => $this->rules->newcomerBelow]),
            null !== $this->mentorships->requestedBy($mentee, $scope) => new MentoringException(Refusal::AlreadyWaiting),
            default => null,
        };
    }

    /**
     * Asks $mentor, who then accepts or declines.
     *
     * @throws MentoringException
     */
    public function request(MentoringUserInterface $mentee, MentoringUserInterface $mentor, ?object $scope = null): AbstractMentorship
    {
        if ($mentee === $mentor) {
            throw new MentoringException(Refusal::Self);
        }

        return $this->locked([$mentee, $mentor], function () use ($mentee, $mentor, $scope): AbstractMentorship|MentoringException {
            $refusal = $this->whyNotAsk($mentee, $scope) ?? $this->whyNotMentor($mentor, $scope);
            if (null !== $refusal) {
                return $refusal;
            }
            if (!$this->game->mayPair($mentor, $mentee, $scope)) {
                return new MentoringException(Refusal::NotTogether);
            }

            return $this->add($mentor, $mentee, $scope, false);
        });
    }

    /**
     * Pairs the newcomer at once with the first of $candidates who can take
     * them, without a request. The game finds the candidates, best first.
     *
     * @param iterable<MentoringUserInterface> $candidates
     *
     * @throws MentoringException
     */
    public function match(MentoringUserInterface $mentee, iterable $candidates, ?object $scope = null): AbstractMentorship
    {
        $candidates = [...$candidates];

        return $this->locked([$mentee, ...$candidates], function () use ($mentee, $candidates, $scope): AbstractMentorship|MentoringException {
            $refusal = $this->whyNotAsk($mentee, $scope);
            if (null !== $refusal) {
                return $refusal;
            }
            foreach ($candidates as $mentor) {
                if ($mentor !== $mentee && null === $this->whyNotMentor($mentor, $scope) && $this->game->mayPair($mentor, $mentee, $scope)) {
                    return $this->add($mentor, $mentee, $scope, true);
                }
            }

            return new MentoringException(Refusal::NoMentorFree);
        });
    }

    /** @throws MentoringException */
    public function cancelRequest(MentoringUserInterface $mentee, ?object $scope = null): void
    {
        $this->locked([$mentee], function () use ($mentee, $scope): ?MentoringException {
            $request = $this->mentorships->requestedBy($mentee, $scope);
            if (null === $request) {
                return new MentoringException(Refusal::NothingRequested);
            }
            $this->close($request, MentorshipStatus::Declined, MentorshipChange::Cancelled, $mentee);

            return null;
        });
    }

    /** @throws MentoringException */
    public function accept(MentoringUserInterface $mentor, AbstractMentorship $mentorship): void
    {
        $this->locked([$mentor, $mentorship->getMentee()], function () use ($mentor, $mentorship): ?MentoringException {
            $refusal = $this->whyNotAnswer($mentor, $mentorship) ?? $this->whyNotMentor($mentor, $mentorship->getScope());
            if (null !== $refusal) {
                return $refusal;
            }
            // They may have outgrown it while waiting.
            if ($this->game->progressOf($mentorship->getMentee(), $mentorship->getScope()) >= $this->rules->newcomerBelow) {
                $mentorship->close(MentorshipStatus::Declined, $this->clock->now());

                return new MentoringException(Refusal::Outgrown);
            }
            if (!$this->game->mayPair($mentor, $mentorship->getMentee(), $mentorship->getScope())) {
                return new MentoringException(Refusal::NotTogether);
            }

            $mentorship->start($this->clock->now());
            $this->entityManager->flush();
            $this->game->changed($mentorship, MentorshipChange::Started, $mentor);

            return null;
        });
    }

    /** @throws MentoringException */
    public function decline(MentoringUserInterface $mentor, AbstractMentorship $mentorship): void
    {
        $this->locked([$mentor], function () use ($mentor, $mentorship): ?MentoringException {
            $refusal = $this->whyNotAnswer($mentor, $mentorship);
            if (null === $refusal) {
                $this->close($mentorship, MentorshipStatus::Declined, MentorshipChange::Declined, $mentor);
            }

            return $refusal;
        });
    }

    /**
     * Either side stops.
     *
     * @throws MentoringException
     */
    public function end(MentoringUserInterface $by, AbstractMentorship $mentorship): void
    {
        if (!$mentorship->involves($by)) {
            throw new MentoringException(Refusal::NotYours);
        }

        $this->locked([], function () use ($by, $mentorship): ?MentoringException {
            $this->entityManager->refresh($mentorship, LockMode::PESSIMISTIC_WRITE);
            if (!$mentorship->isActive()) {
                return new MentoringException(Refusal::AlreadyOver);
            }
            $this->close($mentorship, MentorshipStatus::Ended, MentorshipChange::Ended, $by);

            return null;
        });
    }

    /**
     * Pays the milestones the mentee has reached since the last time, and
     * graduates them at the last one. Call it when their progress changed, or
     * for all of them now and then: nothing is paid twice.
     *
     * @param int|null $progress when the caller already knows it
     *
     * @return list<int> the milestones paid
     */
    public function advance(AbstractMentorship $mentorship, ?int $progress = null): array
    {
        $progress ??= $this->game->progressOf($mentorship->getMentee(), $mentorship->getScope());
        if (!$mentorship->isActive() || [] === $this->rules->due($mentorship->getMilestonePaid(), $progress)) {
            return [];
        }

        $mentor = $mentorship->getMentor();

        // Both, as both are paid. The mentor's lock also keeps two of their mentees from passing max_rewarded_mentees at once.
        return $this->locked([$mentor, $mentorship->getMentee()], function () use ($mentorship, $mentor, $progress): array {
            $this->entityManager->refresh($mentorship, LockMode::PESSIMISTIC_WRITE);
            $due = $mentorship->isActive() ? $this->rules->due($mentorship->getMilestonePaid(), $progress) : [];
            if ([] === $due) {
                return [];
            }

            $canEarn = $this->game->canEarn($mentor);
            $rewarded = $mentorship->getMilestonePaid() >= $this->rules->milestones[0]
                ? $mentorship->isMentorRewarded()
                : $canEarn && (null === $this->rules->maxRewardedMentees || $this->mentorships->countRewarded($mentor) < $this->rules->maxRewardedMentees);
            foreach ($due as $milestone) {
                $mentorship->markMilestonePaid($milestone, $rewarded);
                // Saved first, so the game can re-read the players without losing the previous milestone's payment.
                $this->entityManager->flush();
                $this->game->milestoneReached($mentorship, $milestone, $rewarded && $canEarn);
            }
            if ($mentorship->getMilestonePaid() >= $this->rules->graduation()) {
                $this->close($mentorship, MentorshipStatus::Graduated, MentorshipChange::Graduated, null);
            }

            return $due;
        });
    }

    /** For when an account is deleted: ends what they had, on both sides, takes them off the board and clears their pitch. */
    public function forget(MentoringUserInterface $user): void
    {
        $this->locked([$user], function () use ($user): null {
            $user->openAsMentor(null);
            $user->closeAsMentor();
            foreach ($this->mentorships->openFor($user) as $mentorship) {
                $this->close($mentorship, $mentorship->isActive() ? MentorshipStatus::Ended : MentorshipStatus::Declined, MentorshipChange::Left, $user);
            }

            return null;
        });
    }

    private function whyNotMentor(MentoringUserInterface $mentor, ?object $scope): ?MentoringException
    {
        return match (true) {
            !$mentor->isMentorOpen(),
            !$this->game->isMentorAround($mentor, $scope),
            $this->game->progressOf($mentor, $scope) < $this->rules->mentorMinimum => new MentoringException(Refusal::NotAvailable),
            $this->mentorships->count($mentor, MentorshipStatus::Active) >= $this->rules->maxMentees => new MentoringException(Refusal::MentorFull, ['%max%' => $this->rules->maxMentees]),
            default => null,
        };
    }

    private function whyNotAnswer(MentoringUserInterface $mentor, AbstractMentorship $mentorship): ?MentoringException
    {
        $this->entityManager->refresh($mentorship, LockMode::PESSIMISTIC_WRITE);

        return $mentorship->isRequested() && $mentorship->getMentor() === $mentor ? null : new MentoringException(Refusal::NotPending);
    }

    private function add(MentoringUserInterface $mentor, MentoringUserInterface $mentee, ?object $scope, bool $matched): AbstractMentorship
    {
        $now = $this->clock->now();
        $mentorship = new ($this->class)($mentor, $mentee, $now, $scope);
        if ($matched) {
            $mentorship->start($now);
        }
        $this->entityManager->persist($mentorship);
        $this->entityManager->flush();
        $this->game->changed($mentorship, $matched ? MentorshipChange::Matched : MentorshipChange::Requested, $mentee);

        return $mentorship;
    }

    private function close(AbstractMentorship $mentorship, MentorshipStatus $status, MentorshipChange $change, ?MentoringUserInterface $by): void
    {
        $mentorship->close($status, $this->clock->now());
        $this->entityManager->flush();
        $this->game->changed($mentorship, $change, $by);
    }

    /**
     * Runs $work in a transaction, holding the rows of $users (always locked
     * in the same order, so two can't wait for each other).
     *
     * A refusal is returned, not thrown: an exception would close the
     * EntityManager.
     *
     * @template T
     *
     * @param list<MentoringUserInterface>      $users
     * @param \Closure(): (T|MentoringException) $work
     *
     * @return T
     *
     * @throws MentoringException
     */
    private function locked(array $users, \Closure $work): mixed
    {
        usort($users, static fn (MentoringUserInterface $a, MentoringUserInterface $b): int => $a->getId() <=> $b->getId());
        $result = $this->entityManager->wrapInTransaction(function () use ($users, $work): mixed {
            foreach ($users as $user) {
                $this->entityManager->lock($user, LockMode::PESSIMISTIC_WRITE);
            }

            return $work();
        });
        if ($result instanceof MentoringException) {
            throw $result;
        }

        return $result;
    }
}
