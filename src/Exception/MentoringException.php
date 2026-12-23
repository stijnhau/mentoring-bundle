<?php

declare(strict_types=1);

namespace Stijnhau\MentoringBundle\Exception;

use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Something the player can't do. Show it with `$e->trans($translator)`, or
 * use $e->refusal to say it in the game's own words.
 */
final class MentoringException extends \DomainException implements TranslatableInterface
{
    public const string DOMAIN = 'stijnhau_mentoring';

    /** @param array<string, int> $parameters */
    public function __construct(
        public readonly Refusal $refusal,
        public readonly array $parameters = [],
    ) {
        parent::__construct('refusal.'.$refusal->value);
    }

    /** For a flash message: the session can't hold an exception. */
    public function message(): TranslatableMessage
    {
        return new TranslatableMessage($this->getMessage(), $this->parameters, self::DOMAIN);
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans($this->getMessage(), $this->parameters, self::DOMAIN, $locale);
    }
}
