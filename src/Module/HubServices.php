<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Module;

use SiloKit\Contracts\Database\HubWork;

/**
 * Services for modules with Hub records (D52 A4). Core's module services implement it; a module that needs
 * the Hub checks for it at boot and refuses to boot without it. Kept apart from Services so that existing
 * implementations and test doubles of Services stay valid.
 */
interface HubServices extends Services
{
    public function hubWork(): HubWork;
}
