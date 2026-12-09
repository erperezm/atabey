<?php

namespace App\Printing;

/** The life of a print agent (ATB-13.13). */
enum AgentStatus: string
{
    /** Its pairing code was made and can still be used. */
    case Pending = 'pending';
    /** Its pairing code ran out before the agent used it. */
    case Expired = 'expired';
    /** The agent used the code and has its token. */
    case Paired = 'paired';
    /** The token was cut off; the agent can no longer take jobs. */
    case Revoked = 'revoked';
}
