<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Security;

use SiloKit\Contracts\Module\Extension;

/** What the security module offers other modules at boot, without them depending on it (D28, D36). */
interface SecurityExtension extends Extension
{
    public function freezeCheck(): FreezeCheck;

    public function signals(): SecuritySignals;
}
