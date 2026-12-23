<?php

declare(strict_types=1);

namespace Stijnhau\MentoringBundle\Tests;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\TestWith;
use Stijnhau\MentoringBundle\Exception\MentoringException;
use Stijnhau\MentoringBundle\Exception\Refusal;
use Stijnhau\MentoringBundle\Model\MentorshipStatus;
use Stijnhau\MentoringBundle\Service\Mentoring;
use Stijnhau\MentoringBundle\Service\Mentorships;
use Stijnhau\MentoringBundle\StijnhauMentoringBundle;
use Stijnhau\MentoringBundle\Tests\App\Entity\Mentorship;
use Stijnhau\MentoringBundle\Tests\App\Entity\User;
use Stijnhau\MentoringBundle\Tests\App\Entity\World;
use Stijnhau\MentoringBundle\Tests\App\Game;
use Stijnhau\MentoringBundle\Tests\App\TestKernel;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\Yaml\Yaml;
use Symfony\Contracts\Translation\TranslatorInterface;

final class MentoringTest extends KernelTestCase
{
    private Mentoring $mentoring;
    private Mentorships $mentorships;
    private EntityManagerInterface $em;
    private Game $game;

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    protected function setUp(): void
    {
        $this->boot('test');
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        restore_exception_handler();
    }

    public function testARequestAcceptedStartsAMentorship(): void
    {
        $mentor = $this->mentor('Vera', "  I know \n every trick ");
        self::assertSame('I know every trick', $mentor->getMentorPitch());
        $mentee = $this->user('Nick');

        $mentorship = $this->mentoring->request($mentee, $mentor);
        self::assertSame($mentorship, $this->mentorships->requestedBy($mentee));
        self::assertNull($this->mentorships->activeFor($mentee));

        $this->mentoring->accept($mentor, $mentorship);
        self::assertSame($mentorship, $this->mentorships->activeFor($mentee));
        self::assertSame([$mentorship], $this->mentorships->ofMentor($mentor, MentorshipStatus::Active));
        self::assertSame([$mentorship], $this->mentorships->active());
        self::assertEquals(new \DateTimeImmutable('2026-01-01 12:00:00'), $mentorship->getStartedAt());
        self::assertSame(['Requested by Nick', 'Started by Vera'], $this->game->log);
    }

    public function testWhoCanVolunteer(): void
    {
        $this->assertRefused(Refusal::NotExperienced, fn () => $this->mentoring->volunteer($this->user('Nick', 14)));
        $veteran = $this->user('Vera', 15);
        $this->assertRefused(Refusal::PitchTooLong, fn () => $this->mentoring->volunteer($veteran, str_repeat('é', 201)));
        self::assertFalse($veteran->isMentorOpen());

        $this->mentoring->volunteer($veteran, str_repeat('é', 200));
        self::assertTrue($veteran->isMentorOpen());
    }

    public function testWhoCanAskWhom(): void
    {
        $mentor = $this->mentor('Vera');
        $mentee = $this->user('Nick');

        $this->assertRefused(Refusal::Self, fn () => $this->mentoring->request($mentor, $mentor));
        $this->assertRefused(Refusal::NotANewcomer, fn () => $this->mentoring->request($this->user('Olga', 5), $mentor));
        $this->assertRefused(Refusal::NotAvailable, fn () => $this->mentoring->request($mentee, $this->user('Closed', 30)));

        $mentor->banned = true;
        $this->assertRefused(Refusal::NotAvailable, fn () => $this->mentoring->request($mentee, $mentor));
        $mentor->banned = false;
        $this->game->mayPair = false;
        $this->assertRefused(Refusal::NotTogether, fn () => $this->mentoring->request($mentee, $mentor));
        $this->game->mayPair = true;

        $mentorship = $this->mentoring->request($mentee, $mentor);
        $this->assertRefused(Refusal::AlreadyWaiting, fn () => $this->mentoring->request($mentee, $this->mentor('Other')));
        $this->mentoring->accept($mentor, $mentorship);
        $this->assertRefused(Refusal::AlreadyMentored, fn () => $this->mentoring->request($mentee, $this->mentor('Another')));
    }

    public function testAMentorHasOnlySoMuchRoom(): void
    {
        $mentor = $this->mentor('Vera');
        // Three may ask; the third can't be accepted.
        $requests = array_map(fn (int $i): object => $this->mentoring->request($this->user('N'.$i), $mentor), [1, 2, 3]);
        $this->mentoring->accept($mentor, $requests[0]);
        $this->mentoring->accept($mentor, $requests[1]);
        $this->assertRefused(Refusal::MentorFull, fn () => $this->mentoring->accept($mentor, $requests[2]));
        self::assertTrue($requests[2]->isRequested(), 'It keeps waiting for room.');
        self::assertSame(2, $this->mentorships->count($mentor, MentorshipStatus::Active));
        self::assertSame([$mentor->getId() => 1], $this->mentorships->counts([$mentor, $this->mentor('Free')], MentorshipStatus::Requested));
    }

    public function testAnswering(): void
    {
        $mentor = $this->mentor('Vera');
        $mentee = $this->user('Nick');
        $this->assertRefused(Refusal::NothingRequested, fn () => $this->mentoring->cancelRequest($mentee));

        $first = $this->mentoring->request($mentee, $mentor);
        $this->assertRefused(Refusal::NotPending, fn () => $this->mentoring->accept($this->mentor('Other'), $first));
        $this->assertRefused(Refusal::NotPending, fn () => $this->mentoring->accept($mentee, $first));
        $this->mentoring->decline($mentor, $first);
        $this->assertRefused(Refusal::NotPending, fn () => $this->mentoring->accept($mentor, $first));

        $second = $this->mentoring->request($mentee, $mentor);
        $this->mentoring->cancelRequest($mentee);
        self::assertSame(MentorshipStatus::Declined, $second->getStatus());

        $third = $this->mentoring->request($mentee, $mentor);
        $mentee->level = 5;
        $this->em->flush();
        $this->assertRefused(Refusal::Outgrown, fn () => $this->mentoring->accept($mentor, $third));
        $this->em->refresh($third);
        self::assertSame(MentorshipStatus::Declined, $third->getStatus(), 'Saved, although it was refused.');
    }

    public function testStoppingDeclinesRequestsAndKeepsMentees(): void
    {
        $mentor = $this->mentor('Vera');
        $running = $this->pair($mentor, $this->user('Nick'));
        $waiting = $this->mentoring->request($this->user('Olga'), $mentor);

        $this->mentoring->stopVolunteering($mentor);

        self::assertFalse($mentor->isMentorOpen());
        self::assertTrue($running->isActive());
        self::assertSame(MentorshipStatus::Declined, $waiting->getStatus());
    }

    public function testEitherSideEndsItOnce(): void
    {
        $mentorship = $this->pair($this->mentor('Vera'), $mentee = $this->user('Nick'));
        $this->assertRefused(Refusal::NotYours, fn () => $this->mentoring->end($this->user('Olga'), $mentorship));

        $this->mentoring->end($mentee, $mentorship);

        self::assertSame(MentorshipStatus::Ended, $mentorship->getStatus());
        self::assertSame('Ended by Nick', end($this->game->log));
        $this->assertRefused(Refusal::AlreadyOver, fn () => $this->mentoring->end($mentee, $mentorship));
        self::assertNull($this->mentoring->whyNotAsk($mentee), 'Nothing was paid, so they can try another.');
    }

    public function testMilestonesPayOnceAndTheLastOneGraduates(): void
    {
        $mentorship = $this->pair($mentor = $this->mentor('Vera'), $mentee = $this->user('Nick', 1));
        self::assertSame([], $this->mentoring->advance($mentorship));

        $mentee->level = 11;
        self::assertSame([5, 10], $this->mentoring->advance($mentorship), 'Both it passed.');
        self::assertSame([], $this->mentoring->advance($mentorship));
        self::assertSame([15, 15], [$mentor->money, $mentee->money]);

        self::assertSame([20], $this->mentoring->advance($mentorship, 25), 'A progress the caller knows.');
        self::assertSame([35, 35], [$mentor->money, $mentee->money]);
        self::assertSame(MentorshipStatus::Graduated, $mentorship->getStatus());
        self::assertSame('Graduated by nobody', end($this->game->log));
        self::assertSame([], $this->mentoring->advance($mentorship, 99));
    }

    public function testNoSecondMentorOnceAMilestoneWasPaid(): void
    {
        $mentorship = $this->pair($this->mentor('Vera'), $mentee = $this->user('Nick'));
        $this->mentoring->advance($mentorship, 5);
        $this->mentoring->end($mentee, $mentorship);

        // Even if their progress somehow went down again.
        self::assertSame(1, $mentee->level);
        self::assertSame(Refusal::NotANewcomer, $this->mentoring->whyNotAsk($mentee)?->refusal);
    }

    public function testAMentorEarnsFromSoManyMentees(): void
    {
        $mentor = $this->mentor('Vera');
        foreach (['A', 'B', 'C'] as $name) {
            $mentorship = $this->pair($mentor, $mentee = $this->user($name));
            $this->mentoring->advance($mentorship, 20);
            self::assertSame(35, $mentee->money);
            self::assertSame('C' !== $name, $mentorship->isMentorRewarded());
        }
        self::assertSame(70, $mentor->money);
        self::assertSame(2, $this->mentorships->countRewarded($mentor));
    }

    public function testABannedMentorMissesWhatIsPaidMeanwhile(): void
    {
        $mentorship = $this->pair($mentor = $this->mentor('Vera'), $mentee = $this->user('Nick'));
        $this->mentoring->advance($mentorship, 5);
        $mentor->banned = true;
        $this->mentoring->advance($mentorship, 10);
        $mentor->banned = false;
        $this->mentoring->advance($mentorship, 20);

        self::assertSame([25, 35], [$mentor->money, $mentee->money]);
    }

    public function testADeletedAccountLeavesNothingRunning(): void
    {
        $leaver = $this->mentor('Vera', 'Call me on 555-1234');
        $running = $this->pair($leaver, $mentee = $this->user('Nick'));
        $waiting = $this->mentoring->request($this->user('Olga'), $leaver);

        $this->mentoring->forget($leaver);

        self::assertFalse($leaver->isMentorOpen());
        self::assertNull($leaver->getMentorPitch());
        self::assertSame([MentorshipStatus::Ended, MentorshipStatus::Declined], [$running->getStatus(), $waiting->getStatus()]);
        self::assertSame(['Left by Vera', 'Left by Vera'], \array_slice($this->game->log, -2));
        self::assertNull($this->mentoring->whyNotAsk($mentee));
    }

    public function testMatchingTakesTheFirstCandidateWithRoomPerWorld(): void
    {
        $this->boot('worlds');
        [$one, $two] = [new World(), new World()];
        $this->em->persist($one);
        $this->em->persist($two);
        $closed = $this->user('Closed', 30);
        $mentor = $this->user('Vera', 1);
        $this->mentoring->volunteer($mentor);
        self::assertTrue($mentor->isMentorOpen(), 'The minimum is per world, so not checked yet.');
        $mentor->level = 15;
        $mentee = $this->user('Nick');

        $mentorship = $this->mentoring->match($mentee, [$mentee, $closed, $mentor], $one);
        self::assertSame($mentor, $mentorship->getMentor());
        self::assertTrue($mentorship->isActive());
        self::assertSame($one, $mentorship->getScope());
        self::assertSame(['Matched by Nick'], $this->game->log);

        $this->assertRefused(Refusal::AlreadyMentored, fn () => $this->mentoring->match($mentee, [$mentor], $one));
        $this->mentoring->match($mentee, [$mentor], $two);
        $this->assertRefused(Refusal::NoMentorFree, fn () => $this->mentoring->match($this->user('Olga'), [$mentor], $one));

        $this->expectException(\LogicException::class);
        $this->mentorships->activeFor($mentee);
    }

    public function testEveryRefusalIsTranslated(): void
    {
        foreach (['en', 'nl', 'fr'] as $locale) {
            $texts = Yaml::parseFile(\dirname(__DIR__).'/translations/stijnhau_mentoring.'.$locale.'.yaml')['refusal'];
            self::assertSame(array_column(Refusal::cases(), 'value'), array_keys($texts), $locale);
        }
        $translator = self::getContainer()->get(TranslatorInterface::class);
        $exception = new MentoringException(Refusal::MentorFull, ['%max%' => 2]);
        self::assertStringContainsString('2 newcomers', $exception->trans($translator, 'en'));
        self::assertSame($exception->trans($translator, 'nl'), unserialize(serialize($exception->message()))->trans($translator, 'nl'));
    }

    /** @param array<string, mixed> $config */
    #[TestWith([['milestones' => [10, 5]]])]
    #[TestWith([['milestones' => []]])]
    #[TestWith([['newcomer_below' => 6]])]
    public function testWrongConfiguration(array $config): void
    {
        $extension = (new StijnhauMentoringBundle())->getContainerExtension();
        self::assertNotNull($extension);

        $this->expectException(InvalidConfigurationException::class);
        $extension->load([$config + ['user_class' => User::class, 'mentorship_class' => Mentorship::class, 'game' => Game::class, 'mentor_minimum' => 15, 'milestones' => [5, 10]]], new ContainerBuilder(new ParameterBag(['kernel.environment' => 'test', 'kernel.build_dir' => sys_get_temp_dir()])));
    }

    private function boot(string $environment): void
    {
        self::ensureKernelShutdown();
        $container = self::bootKernel(['environment' => $environment])->getContainer();
        $this->em = $container->get('doctrine')->getManager();
        $this->mentoring = $container->get('test.'.Mentoring::class);
        $this->mentorships = $container->get('test.'.Mentorships::class);
        $this->game = $container->get(Game::class);
        (new SchemaTool($this->em))->createSchema($this->em->getMetadataFactory()->getAllMetadata());
    }

    private function user(string $name, int $level = 1): User
    {
        $user = new User($name, $level);
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    private function mentor(string $name, ?string $pitch = null): User
    {
        $mentor = $this->user($name, 15);
        $this->mentoring->volunteer($mentor, $pitch);

        return $mentor;
    }

    private function pair(User $mentor, User $mentee): Mentorship
    {
        $mentorship = $this->mentoring->request($mentee, $mentor);
        \assert($mentorship instanceof Mentorship);
        $this->mentoring->accept($mentor, $mentorship);

        return $mentorship;
    }

    private function assertRefused(Refusal $refusal, \Closure $action): void
    {
        try {
            $action();
        } catch (MentoringException $e) {
            self::assertSame($refusal, $e->refusal);
            self::assertTrue($this->em->isOpen());

            return;
        }
        self::fail('Not refused: '.$refusal->name);
    }
}
