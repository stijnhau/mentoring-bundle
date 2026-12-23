<?php

declare(strict_types=1);

namespace Stijnhau\MentoringBundle;

use Stijnhau\MentoringBundle\Model\AbstractMentorship;
use Stijnhau\MentoringBundle\Model\MentoringUserInterface;
use Stijnhau\MentoringBundle\Service\Mentoring;
use Stijnhau\MentoringBundle\Service\Mentorships;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * stijnhau_mentoring:
 *     user_class: App\Entity\User                # implements MentoringUserInterface
 *     mentorship_class: App\Entity\Mentorship    # extends AbstractMentorship
 *     game: App\Mentoring\MentoringGame          # implements MentoringGameInterface
 *     mentor_minimum: 15                         # progress a mentor needs
 *     milestones: [5, 10, 20]                    # progress that pays; the last one graduates
 *     newcomer_below: ~                          # default, and at most, the first milestone
 *     max_mentees: 3                             # per mentor, at the same time
 *     max_rewarded_mentees: ~                    # mentees a mentor earns from, ever; default no limit
 *     pitch_max_length: 200                      # at most 200 (MentorTrait's column)
 *     scope_field: ~                             # the mentorship's field for the world, if there are several
 */
final class StijnhauMentoringBundle extends AbstractBundle
{
    protected string $extensionAlias = 'stijnhau_mentoring';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('user_class')->isRequired()->cannotBeEmpty()->end()
                ->scalarNode('mentorship_class')->isRequired()->cannotBeEmpty()->end()
                ->scalarNode('game')->isRequired()->cannotBeEmpty()->end()
                ->integerNode('mentor_minimum')->isRequired()->min(0)->end()
                ->arrayNode('milestones')
                    ->isRequired()
                    ->requiresAtLeastOneElement()
                    ->integerPrototype()->min(1)->end()
                    ->validate()
                        ->always(static function (array $milestones): array {
                            $sorted = array_values(array_unique($milestones));
                            sort($sorted);
                            if ($sorted !== array_values($milestones)) {
                                throw new \InvalidArgumentException('Give each milestone once, lowest first.');
                            }

                            return $sorted;
                        })
                    ->end()
                ->end()
                ->integerNode('newcomer_below')->defaultNull()->min(1)->end()
                ->integerNode('max_mentees')->defaultValue(3)->min(1)->end()
                ->integerNode('max_rewarded_mentees')->defaultNull()->min(0)->end()
                ->integerNode('pitch_max_length')->defaultValue(200)->min(1)->max(200)->end()
                ->scalarNode('scope_field')->defaultNull()->end()
            ->end()
            ->validate()
                // Else a newcomer could start past a milestone and be paid for it straight away.
                ->ifTrue(static fn (array $config): bool => null !== $config['newcomer_below'] && $config['newcomer_below'] > $config['milestones'][0])
                ->thenInvalid('newcomer_below can be at most the first milestone.')
            ->end();
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $resolve = [];
        foreach ($builder->getExtensionConfig($this->extensionAlias) as $config) {
            if (isset($config['user_class'])) {
                $resolve[MentoringUserInterface::class] = $config['user_class'];
            }
        }

        $builder->prependExtensionConfig('doctrine', ['orm' => [
            'resolve_target_entities' => $resolve,
            'mappings' => [
                'StijnhauMentoringBundle' => [
                    'type' => 'attribute',
                    'is_bundle' => false,
                    'dir' => __DIR__.'/Model',
                    'prefix' => 'Stijnhau\MentoringBundle\Model',
                ],
            ],
        ]]);
    }

    /** @param array<string, mixed> $config */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if (class_exists($config['mentorship_class']) && !is_subclass_of($config['mentorship_class'], AbstractMentorship::class)) {
            throw new \InvalidArgumentException(\sprintf('stijnhau_mentoring.mentorship_class (%s) must extend %s.', $config['mentorship_class'], AbstractMentorship::class));
        }

        $services = $container->services()->defaults()->private();

        $services->set(MentoringRules::class)
            ->args([
                $config['mentor_minimum'],
                $config['newcomer_below'] ?? $config['milestones'][0],
                $config['milestones'],
                $config['max_mentees'],
                $config['max_rewarded_mentees'],
                $config['pitch_max_length'],
            ]);

        $services->set(Mentorships::class)
            ->args([service('doctrine.orm.entity_manager'), $config['mentorship_class'], $config['scope_field']]);

        $services->set(Mentoring::class)
            ->args([
                service('doctrine.orm.entity_manager'),
                service(Mentorships::class),
                service($config['game']),
                service(MentoringRules::class),
                service('clock'),
                $config['mentorship_class'],
                $config['scope_field'],
            ]);
    }
}
