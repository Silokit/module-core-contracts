<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Authentication;

/** Contracts `authentication/agent-client-status` (D73 AG1): registered clients start unverified; a blocked one's delegations end at once. */
enum AgentClientStatus: string
{
    case Unverified = 'unverified';
    case Verified = 'verified';
    case Blocked = 'blocked';
}
