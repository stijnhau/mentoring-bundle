<?php

declare(strict_types=1);

namespace Stijnhau\MentoringBundle\Model;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A veteran (mentor) and a newcomer (mentee). The app maps a concrete
 * subclass (`stijnhau_mentoring.mentorship_class`). One row per request or
 * match, kept after it ends: what it paid is what stops the same milestone
 * from paying twice.
 *
 * A game with several worlds adds the world as a field, sets it from $scope
 * in its constructor, returns it from getScope() and names the field in
 * `stijnhau_mentoring.scope_field`.
 */
#[ORM\MappedSuperclass]
abstract class AbstractMentorship
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    protected ?int $id = null;

    #[ORM\ManyToOne(targetEntity: MentoringUserInterface::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    protected MentoringUserInterface $mentor;

    #[ORM\ManyToOne(targetEntity: MentoringUserInterface::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    protected MentoringUserInterface $mentee;

    #[ORM\Column(length: 20, enumType: MentorshipStatus::class)]
    protected MentorshipStatus $status = MentorshipStatus::Requested;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    protected \DateTimeImmutable $requestedAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    protected ?\DateTimeImmutable $startedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    protected ?\DateTimeImmutable $endedAt = null;

    /** The highest milestone that has been paid. */
    #[ORM\Column(options: ['default' => 0])]
    protected int $milestonePaid = 0;

    /** Whether the mentor earns from this mentee: decided once, at the first milestone (max_rewarded_mentees). */
    #[ORM\Column(options: ['default' => false])]
    protected bool $mentorRewarded = false;

    public function __construct(MentoringUserInterface $mentor, MentoringUserInterface $mentee, \DateTimeImmutable $requestedAt, ?object $scope = null)
    {
        $this->mentor = $mentor;
        $this->mentee = $mentee;
        $this->requestedAt = $requestedAt;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getMentor(): MentoringUserInterface
    {
        return $this->mentor;
    }

    public function getMentee(): MentoringUserInterface
    {
        return $this->mentee;
    }

    /** The world it is for, in a game that has several. */
    public function getScope(): ?object
    {
        return null;
    }

    public function getStatus(): MentorshipStatus
    {
        return $this->status;
    }

    public function isActive(): bool
    {
        return MentorshipStatus::Active === $this->status;
    }

    public function isRequested(): bool
    {
        return MentorshipStatus::Requested === $this->status;
    }

    public function involves(MentoringUserInterface $user): bool
    {
        return $this->mentor === $user || $this->mentee === $user;
    }

    /** The other one of the two. */
    public function otherThan(MentoringUserInterface $user): MentoringUserInterface
    {
        return $this->mentor === $user ? $this->mentee : $this->mentor;
    }

    public function getRequestedAt(): \DateTimeImmutable
    {
        return $this->requestedAt;
    }

    public function getStartedAt(): ?\DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getEndedAt(): ?\DateTimeImmutable
    {
        return $this->endedAt;
    }

    public function getMilestonePaid(): int
    {
        return $this->milestonePaid;
    }

    public function isMentorRewarded(): bool
    {
        return $this->mentorRewarded;
    }

    /** Use Service\Mentoring, which checks the rules. */
    public function start(\DateTimeImmutable $at): void
    {
        $this->status = MentorshipStatus::Active;
        $this->startedAt = $at;
    }

    /** Use Service\Mentoring, which checks the rules. */
    public function close(MentorshipStatus $status, \DateTimeImmutable $at): void
    {
        $this->status = $status;
        $this->endedAt = $at;
    }

    /** Use Service\Mentoring, which checks the rules. */
    public function markMilestonePaid(int $milestone, bool $mentorRewarded): void
    {
        $this->milestonePaid = $milestone;
        $this->mentorRewarded = $mentorRewarded;
    }
}
