<?php

declare(strict_types=1);

namespace Stijnhau\MentoringBundle\Tests\App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Stijnhau\MentoringBundle\Model\MentoringUserInterface;
use Stijnhau\MentoringBundle\Model\MentorTrait;

#[ORM\Entity]
#[ORM\Table(name: 'app_user')]
class User implements MentoringUserInterface
{
    use MentorTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    public int $money = 0;

    #[ORM\Column]
    public bool $banned = false;

    public function __construct(#[ORM\Column] public string $name, #[ORM\Column] public int $level)
    {
    }

    public function getId(): ?int
    {
        return $this->id;
    }
}
