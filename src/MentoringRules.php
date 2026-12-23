<?php

declare(strict_types=1);

namespace Stijnhau\MentoringBundle;

/** The game's numbers, from its configuration. Shown on its mentoring page too. */
final readonly class MentoringRules
{
    /**
     * @param int            $mentorMinimum      progress a mentor needs
     * @param int            $newcomerBelow      only players below this progress can ask for a mentor
     * @param non-empty-list<int> $milestones    progress at which a mentorship pays, ascending; the last one graduates
     * @param int            $maxMentees         a mentor's mentees at the same time
     * @param int|null       $maxRewardedMentees mentees a mentor earns from, ever; null for no limit
     */
    public function __construct(
        public int $mentorMinimum,
        public int $newcomerBelow,
        public array $milestones,
        public int $maxMentees,
        public ?int $maxRewardedMentees,
        public int $pitchMaxLength,
    ) {
    }

    public function graduation(): int
    {
        return $this->milestones[array_key_last($this->milestones)];
    }

    /** The first milestone above $paid; null after the last. */
    public function nextMilestone(int $paid): ?int
    {
        return array_find($this->milestones, static fn (int $milestone): bool => $milestone > $paid);
    }

    /** @return list<int> the milestones above $paid that $progress has reached */
    public function due(int $paid, int $progress): array
    {
        return array_values(array_filter($this->milestones, static fn (int $milestone): bool => $milestone > $paid && $milestone <= $progress));
    }
}
