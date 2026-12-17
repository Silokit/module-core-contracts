<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Identity;

/**
 * Implemented by the Extension of a module whose manifest declares `personal_data: true` (D68 E2). Core collects
 * the erasers at boot; a module declaring personal data without one makes erasure refuse with ERASURE_UNAVAILABLE.
 */
interface ProvidesPersonErasers
{
    /** @return list<PersonEraser> */
    public function personErasers(): array;
}
