<?php

declare(strict_types=1);

namespace Stijnhau\MentoringBundle\Tests\App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Stijnhau\MentoringBundle\Model\AbstractMentorship;
use Stijnhau\MentoringBundle\Model\MentoringUserInterface;

/** Used with a world and without. */
#[ORM\Entity]
class Mentorship extends AbstractMentorship
{
    #[ORM\ManyToOne]
    private ?World $world;

    public function __construct(MentoringUserInterface $mentor, MentoringUserInterface $mentee, \DateTimeImmutable $requestedAt, ?object $scope = null)
    {
        parent::__construct($mentor, $mentee, $requestedAt, $scope);
        \assert(null === $scope || $scope instanceof World);
        $this->world = $scope;
    }

    public function getScope(): ?World
    {
        return $this->world;
    }
}
