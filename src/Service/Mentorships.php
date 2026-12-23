<?php

declare(strict_types=1);

namespace Stijnhau\MentoringBundle\Service;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Stijnhau\MentoringBundle\Model\AbstractMentorship;
use Stijnhau\MentoringBundle\Model\MentoringUserInterface;
use Stijnhau\MentoringBundle\Model\MentorshipStatus;

/** Finds mentorships. */
final readonly class Mentorships
{
    /** @param class-string<AbstractMentorship> $class */
    public function __construct(
        private EntityManagerInterface $entityManager,
        private string $class,
        private ?string $scopeField,
    ) {
    }

    public function find(int $id): ?AbstractMentorship
    {
        return $this->entityManager->find($this->class, $id);
    }

    public function activeFor(MentoringUserInterface $mentee, ?object $scope = null): ?AbstractMentorship
    {
        return $this->ofMentee($mentee, MentorshipStatus::Active, $scope);
    }

    /** Their request that still waits for an answer. */
    public function requestedBy(MentoringUserInterface $mentee, ?object $scope = null): ?AbstractMentorship
    {
        return $this->ofMentee($mentee, MentorshipStatus::Requested, $scope);
    }

    /** @return list<AbstractMentorship> every running one, for a job that calls Mentoring::advance() on each */
    public function active(): array
    {
        return $this->query()
            ->andWhere('m.status = :active')
            ->setParameter('active', MentorshipStatus::Active)
            ->orderBy('m.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /** @return list<AbstractMentorship> oldest first, with the mentees loaded */
    public function ofMentor(MentoringUserInterface $mentor, MentorshipStatus $status): array
    {
        return $this->query()
            ->addSelect('mentee')
            ->join('m.mentee', 'mentee')
            ->andWhere('m.mentor = :mentor')
            ->andWhere('m.status = :status')
            ->setParameter('mentor', $mentor)
            ->setParameter('status', $status)
            ->orderBy('m.requestedAt', 'ASC')
            ->addOrderBy('m.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function count(MentoringUserInterface $mentor, MentorshipStatus $status): int
    {
        return $this->counts([$mentor], $status)[(int) $mentor->getId()] ?? 0;
    }

    /**
     * For a board of mentors, in one query.
     *
     * @param list<MentoringUserInterface> $mentors
     *
     * @return array<int, int> mentor id => how many; none left out
     */
    public function counts(array $mentors, MentorshipStatus $status): array
    {
        if ([] === $mentors) {
            return [];
        }

        $rows = $this->query()
            ->select('IDENTITY(m.mentor) AS mentor', 'COUNT(m.id) AS amount')
            ->andWhere('m.mentor IN (:mentors)')
            ->andWhere('m.status = :status')
            ->groupBy('m.mentor')
            ->setParameter('mentors', $mentors)
            ->setParameter('status', $status)
            ->getQuery()
            ->getScalarResult();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row['mentor']] = (int) $row['amount'];
        }

        return $counts;
    }

    /** How many mentees this mentor has earned from, see max_rewarded_mentees. */
    public function countRewarded(MentoringUserInterface $mentor): int
    {
        return (int) $this->query()
            ->select('COUNT(m.id)')
            ->andWhere('m.mentor = :mentor')
            ->andWhere('m.mentorRewarded = true')
            ->setParameter('mentor', $mentor)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** Whether any mentorship of theirs, ended ones too, paid $milestone or a later one. */
    public function hasPaid(MentoringUserInterface $mentee, int $milestone, ?object $scope = null): bool
    {
        return 0 < (int) $this->inScope($scope)
            ->select('COUNT(m.id)')
            ->andWhere('m.mentee = :mentee')
            ->andWhere('m.milestonePaid >= :milestone')
            ->setParameter('mentee', $mentee)
            ->setParameter('milestone', $milestone)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /** @return list<AbstractMentorship> running or waiting, on either side */
    public function openFor(MentoringUserInterface $user): array
    {
        return $this->query()
            ->andWhere('m.mentor = :user OR m.mentee = :user')
            ->andWhere('m.status IN (:open)')
            ->setParameter('user', $user)
            ->setParameter('open', [MentorshipStatus::Requested, MentorshipStatus::Active])
            ->orderBy('m.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    private function ofMentee(MentoringUserInterface $mentee, MentorshipStatus $status, ?object $scope): ?AbstractMentorship
    {
        return $this->inScope($scope)
            ->andWhere('m.mentee = :mentee')
            ->andWhere('m.status = :status')
            ->setParameter('mentee', $mentee)
            ->setParameter('status', $status)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    private function inScope(?object $scope): QueryBuilder
    {
        if ((null === $scope) !== (null === $this->scopeField)) {
            throw new \LogicException(null === $scope ? 'This game has a scope_field: say which scope.' : 'Set stijnhau_mentoring.scope_field to use a scope.');
        }

        return null === $scope ? $this->query() : $this->query()->andWhere('m.'.$this->scopeField.' = :scope')->setParameter('scope', $scope);
    }

    private function query(): QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()->select('m')->from($this->class, 'm');
    }
}
