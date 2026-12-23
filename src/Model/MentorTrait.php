<?php

declare(strict_types=1);

namespace Stijnhau\MentoringBundle\Model;

use Doctrine\ORM\Mapping as ORM;

/** The volunteering half of MentoringUserInterface, for the user entity. */
trait MentorTrait
{
    #[ORM\Column(options: ['default' => false])]
    private bool $mentorOpen = false;

    /** What newcomers read about them on the board. */
    #[ORM\Column(length: 200, nullable: true)]
    private ?string $mentorPitch = null;

    public function isMentorOpen(): bool
    {
        return $this->mentorOpen;
    }

    public function getMentorPitch(): ?string
    {
        return $this->mentorPitch;
    }

    public function openAsMentor(?string $pitch): void
    {
        $this->mentorOpen = true;
        $this->mentorPitch = $pitch;
    }

    /** The pitch stays, for when they open again. */
    public function closeAsMentor(): void
    {
        $this->mentorOpen = false;
    }
}
