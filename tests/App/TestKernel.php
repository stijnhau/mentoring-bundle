<?php

declare(strict_types=1);

namespace Stijnhau\MentoringBundle\Tests\App;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Stijnhau\MentoringBundle\Service\Mentoring;
use Stijnhau\MentoringBundle\Service\Mentorships;
use Stijnhau\MentoringBundle\StijnhauMentoringBundle;
use Stijnhau\MentoringBundle\Tests\App\Entity\Mentorship;
use Stijnhau\MentoringBundle\Tests\App\Entity\User;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;

/** "test": one world, and a mentor earns from 2 mentees. "worlds": a scope per world, no limit. */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new DoctrineBundle();
        yield new StijnhauMentoringBundle();
    }

    public function getProjectDir(): string
    {
        return __DIR__;
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/stijnhau_mentoring_bundle_tests/cache/'.$this->environment;
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/stijnhau_mentoring_bundle_tests/log';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'translator' => ['fallbacks' => ['en']],
            'default_locale' => 'en',
        ]);
        $container->extension('doctrine', [
            'dbal' => ['url' => 'sqlite:///:memory:'],
            'orm' => ['mappings' => ['TestApp' => [
                'type' => 'attribute',
                'is_bundle' => false,
                'dir' => __DIR__.'/Entity',
                'prefix' => 'Stijnhau\MentoringBundle\Tests\App\Entity',
            ]]],
        ]);
        $worlds = 'worlds' === $this->environment;
        $container->extension('stijnhau_mentoring', [
            'user_class' => User::class,
            'mentorship_class' => Mentorship::class,
            'game' => Game::class,
            'mentor_minimum' => 15,
            'milestones' => [5, 10, 20],
            'max_mentees' => 2,
            'max_rewarded_mentees' => $worlds ? null : 2,
            'scope_field' => $worlds ? 'world' : null,
        ]);
        $services = $container->services();
        $services->set(Game::class)->autowire()->public();
        $services->alias('test.'.Mentoring::class, Mentoring::class)->public();
        $services->alias('test.'.Mentorships::class, Mentorships::class)->public();
        $services->set('clock', MockClock::class)->args(['2026-01-01 12:00:00'])->public();
    }
}
