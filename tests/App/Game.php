<?php

declare(strict_types=1);

namespace Stijnhau\MentoringBundle\Tests\App;

use Doctrine\ORM\EntityManagerInterface;
use Stijnhau\MentoringBundle\MentoringGameInterface;
use Stijnhau\MentoringBundle\Model\AbstractMentorship;
use Stijnhau\MentoringBundle\Model\MentoringUserInterface;
use Stijnhau\MentoringBundle\Model\MentorshipChange;
use Stijnhau\MentoringBundle\Tests\App\Entity\User;

final class Game implements MentoringGameInterface
{
    /** @var list<string> */
    public array $log = [];
    public bool $mayPair = true;

    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function progressOf(MentoringUserInterface $user, ?object $scope): int
    {
        \assert($user instanceof User);

        return $user->level;
    }

    public function isMentorAround(MentoringUserInterface $mentor, ?object $scope): bool
    {
        return $this->canEarn($mentor);
    }

    public function mayPair(MentoringUserInterface $mentor, MentoringUserInterface $mentee, ?object $scope): bool
    {
        return $this->mayPair;
    }

    public function canEarn(MentoringUserInterface $mentor): bool
    {
        \assert($mentor instanceof User);

        return !$mentor->banned;
    }

    public function milestoneReached(AbstractMentorship $mentorship, int $milestone, bool $mentorEarns): void
    {
        [$mentor, $mentee] = [$mentorship->getMentor(), $mentorship->getMentee()];
        \assert($mentor instanceof User && $mentee instanceof User);
        // As a game does before it changes a balance.
        $this->entityManager->refresh($mentee);
        $this->entityManager->refresh($mentor);
        $mentee->money += $milestone;
        $mentor->money += $mentorEarns ? $milestone : 0;
    }

    public function changed(AbstractMentorship $mentorship, MentorshipChange $change, ?MentoringUserInterface $by): void
    {
        \assert(null !== $mentorship->getId() && (null === $by || $by instanceof User));
        $this->log[] = $change->name.' by '.($by->name ?? 'nobody');
    }
}
