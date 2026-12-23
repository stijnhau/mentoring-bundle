<?php

declare(strict_types=1);

namespace Stijnhau\MentoringBundle\Model;

/** What the app's user entity implements. MentorTrait does all but getId(). */
interface MentoringUserInterface
{
    public function getId(): ?int;

    /** Whether they offer to mentor newcomers. */
    public function isMentorOpen(): bool;

    /** @param string|null $pitch what newcomers read about them; an app without pitches ignores it */
    public function openAsMentor(?string $pitch): void;

    public function closeAsMentor(): void;
}
