<?php

declare(strict_types=1);

namespace Stijnhau\MentoringBundle\Model;

/** Stored by value, so the values must never change. */
enum MentorshipStatus: string
{
    /** The newcomer asked; the mentor hasn't answered yet. */
    case Requested = 'requested';
    /** Turned down, taken back or lapsed before it started. */
    case Declined = 'declined';
    case Active = 'active';
    /** Either side stopped before the last milestone. */
    case Ended = 'ended';
    /** The mentee reached the last milestone. */
    case Graduated = 'graduated';
}
