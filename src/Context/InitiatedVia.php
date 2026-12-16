<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Context;

/**
 * Contracts `common/security-context.initiated_via` (D64, rule policy.initiated-via): whether the person acted through
 * the application's own screens or commands, or confirmed an action the application's AI assistant proposed. The
 * actor is the person either way; an assistant is never a principal.
 */
enum InitiatedVia: string
{
    case Direct = 'direct';
    case Assistant = 'assistant';
}
