<?php

declare(strict_types=1);

namespace Stijnhau\MentoringBundle\Model;

/** What just happened to a mentorship, see MentoringGameInterface::changed(). */
enum MentorshipChange
{
    case Requested;
    /** The newcomer took the request back. */
    case Cancelled;
    /** The mentor said no, or stopped mentoring. */
    case Declined;
    /** The mentor accepted. */
    case Started;
    /** Mentoring::match() paired them, without a request. */
    case Matched;
    case Ended;
    case Graduated;
    /** One of the two deleted their account. */
    case Left;
}
