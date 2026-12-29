<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Context;

/**
 * Contracts `common/security-context.initiated_via` (D64, D73; rule policy.initiated-via): whether the person acted
 * through the application's own screens or commands, confirmed an action the application's AI assistant proposed, or
 * an outside agent they delegated to acted for them. The actor is the person in every case; neither an assistant nor
 * an agent is ever a principal.
 */
enum InitiatedVia: string
{
    case Direct = 'direct';
    case Assistant = 'assistant';
    /** D73: set by Core for a request under a delegation, with the agent client and delegation (SecurityContext::withAgent). */
    case Agent = 'agent';
}
