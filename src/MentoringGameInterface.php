<?php

declare(strict_types=1);

namespace Stijnhau\MentoringBundle;

use Stijnhau\MentoringBundle\Model\AbstractMentorship;
use Stijnhau\MentoringBundle\Model\MentoringUserInterface;
use Stijnhau\MentoringBundle\Model\MentorshipChange;

/**
 * What the bundle asks the game. Name the service in `stijnhau_mentoring.game`.
 *
 * $scope is the world, in a game that has several, else null.
 */
interface MentoringGameInterface
{
    /**
     * How far a player has come, in one number that never goes down (a level,
     * points). It decides who is a newcomer, who may mentor and which
     * milestones are reached.
     */
    public function progressOf(MentoringUserInterface $user, ?object $scope): int;

    /** Whether this mentor is there to be asked at all: not deleted, not banned, playing in $scope. */
    public function isMentorAround(MentoringUserInterface $mentor, ?object $scope): bool;

    /** False for a pair that must not be: a block between them, or one person playing both. */
    public function mayPair(MentoringUserInterface $mentor, MentoringUserInterface $mentee, ?object $scope): bool;

    /** False while a mentor can't be paid (banned). Milestones reached meanwhile are lost to them, not to the mentee. */
    public function canEarn(MentoringUserInterface $mentor): bool;

    /** Pays the milestone. Runs inside the transaction that records it, so it's paid exactly once. */
    public function milestoneReached(AbstractMentorship $mentorship, int $milestone, bool $mentorEarns): void;

    /**
     * Tell the players. Runs inside the same transaction as the change.
     *
     * @param MentoringUserInterface|null $by who did it; null when it happened by itself
     */
    public function changed(AbstractMentorship $mentorship, MentorshipChange $change, ?MentoringUserInterface $by): void;
}
