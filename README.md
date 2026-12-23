# Mentoring bundle

Veterans guide newcomers. A veteran offers to mentor, a newcomer asks one (or is matched with one), and the pair stays together until the newcomer graduates or either stops. Reaching a milestone pays, once.

The bundle keeps the pairs and the rules. Your game says how far a player is, pays the rewards and tells the players, in its own currency and words. It has no pages.

- **Limits**: only newcomers below the first milestone can ask, a mentor has so many mentees at a time, and can earn from only so many in total.
- **Paid once**: a milestone is recorded in the transaction that pays it, and someone who was paid for one can't start over with a new mentor.
- **Safe under load**: every change locks the players involved, so two clicks at once can't get past a limit.
- **Worlds**: a game with several worlds can have a mentorship per world.

Needs PHP 8.4, Symfony 8.1 and Doctrine ORM 3.8.

## Install

```sh
composer require stijnhau/mentoring-bundle
```

```php
// config/bundles.php
Stijnhau\MentoringBundle\StijnhauMentoringBundle::class => ['all' => true],
```

```yaml
# config/packages/stijnhau_mentoring.yaml
stijnhau_mentoring:
    user_class: App\Entity\User
    mentorship_class: App\Entity\Mentorship
    game: App\Mentoring\MentoringGame
    mentor_minimum: 15          # progress a mentor needs
    milestones: [5, 10, 20]     # progress that pays; the last one graduates
    # newcomer_below: 5         # who can ask; default, and at most, the first milestone
    # max_mentees: 3            # per mentor, at the same time
    # max_rewarded_mentees: 10  # mentees a mentor earns from, ever; default no limit
    # pitch_max_length: 200
    # scope_field: world        # see "Several worlds"
```

The user entity implements `MentoringUserInterface`; `MentorTrait` adds the two columns it needs (`mentor_open`, `mentor_pitch`).

```php
#[ORM\Entity]
#[ORM\Index(fields: ['status'])]
class Mentorship extends AbstractMentorship
{
}
```

Then create a migration. The bundle ships none.

## Your side

Implement `MentoringGameInterface`:

| Method | |
|---|---|
| `progressOf()` | How far a player is, in one number: a level, points. |
| `isMentorAround()` | Not deleted, not banned. |
| `mayPair()` | False for a block between the two, or one person with two accounts. |
| `canEarn()` | False while a mentor can't be paid. |
| `milestoneReached()` | Pay it. |
| `changed()` | Tell the players: requested, started, ended, graduated... |

The last two run inside the transaction that records the change. The two players' rows are locked but not re-read: refresh a balance before you add to it.

## Use

`Mentoring` does everything that changes something. What isn't allowed throws a `MentoringException`: show it as it is (it's translated, in English, Dutch and French; for a flash message pass `$e->message()`) or use its `refusal` to say it in your own words.

```php
$mentoring->volunteer($veteran, 'Ask me about tyres.');
$mentorship = $mentoring->request($newcomer, $veteran);
$mentoring->accept($veteran, $mentorship);   // or decline(), or cancelRequest($newcomer)
$mentoring->end($newcomer, $mentorship);     // either side
$mentoring->stopVolunteering($veteran);      // keeps current mentees
$mentoring->whyNotAsk($newcomer);            // null when they can ask

// Without requests: the first of your candidates who can take them.
$mentoring->match($newcomer, $candidates);

// When the mentee's progress changed, or for all of $mentorships->active() in a job.
$mentoring->advance($mentorship);

// When an account is deleted.
$mentoring->forget($user);
```

`Mentorships` finds them (`activeFor()`, `requestedBy()`, `ofMentor()`, `counts()`...) and `MentoringRules` has the configured numbers for your page.

### Several worlds

Add the world to your `Mentorship`, set it from `$scope` in the constructor, return it from `getScope()`, and name the field in `scope_field`. Then pass the world as `$scope` everywhere. A mentor's limits count over all worlds.

## Development

```sh
composer install
vendor/bin/phpunit
```
