<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Module;

use SiloKit\Contracts\Database\HubWork;
use SiloKit\Contracts\Identity\PersonDirectory;

/**
 * Services for modules with Hub records (D52 A4): the Hub unit of work, Core's PERSON directory and the
 * extensions booted earlier. Core's module services implement it; a module that needs
 * the Hub checks for it at boot and refuses to boot without it. Kept apart from Services so that existing
 * implementations and test doubles of Services stay valid.
 */
interface HubServices extends Services
{
    public function hubWork(): HubWork;

    /** Core's PERSON directory, for a module that creates PERSONs as the application's integration would (module-auth's first sign-in). */
    public function persons(): PersonDirectory;

    /** An extension booted before this module (named in its after()), or null when it is not installed. */
    public function extension(string $name): ?Extension;
}
