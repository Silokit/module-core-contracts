<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Context;

use SiloKit\Contracts\Identifier\Id;

/** Server-authenticated input to Silo resolution. Built by the HTTP/job layer from verified credentials. */
final class AuthenticatedRequest
{
    public function __construct(
        public readonly Principal $principal,
        public readonly Id $requestId,
        public readonly Id $correlationId,
        public readonly SecurityContext $security,
        /** The Silo the caller asked for (X-Silo-Id or facade siloId): a hint, not a grant. */
        public readonly ?string $requestedSiloId,
    ) {
    }
}
