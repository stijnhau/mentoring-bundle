<?php

declare(strict_types=1);

namespace Stijnhau\MentoringBundle\Exception;

/** Why something was refused. The value is the key in the `stijnhau_mentoring` translations, after "refusal.". */
enum Refusal: string
{
    case NotExperienced = 'not_experienced';
    case PitchTooLong = 'pitch_too_long';
    case Self = 'self';
    case NotANewcomer = 'not_a_newcomer';
    case AlreadyMentored = 'already_mentored';
    case AlreadyWaiting = 'already_waiting';
    case NotAvailable = 'not_available';
    case MentorFull = 'mentor_full';
    case NotTogether = 'not_together';
    case NoMentorFree = 'no_mentor_free';
    case NothingRequested = 'nothing_requested';
    case NotPending = 'not_pending';
    case Outgrown = 'outgrown';
    case NotYours = 'not_yours';
    case AlreadyOver = 'already_over';
}
