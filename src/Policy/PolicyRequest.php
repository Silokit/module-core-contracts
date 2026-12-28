<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Policy;

use SiloKit\Contracts\Context\SiloContext;

/** Everything spec 2.5 requires Policy to evaluate. */
final class PolicyRequest
{
    /** @param array<string, scalar|null> $attributes resource and business-state attributes */
    public function __construct(
        public readonly SiloContext $context,
        public readonly string $action,
        public readonly string $resourceType,
        public readonly ?string $resourceId,
        public readonly array $attributes = [],
        /** D71: who the data will be shown to; null is the application's own processing. */
        public readonly ?Viewer $viewer = null,
    ) {
    }
}
