<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Module;

/** Capability an optional module registers with the Module Registry. */
interface Extension
{
    /** Registry name, e.g. "domain", "stokvel". Also the facade alias `$kit->{name}` (D6). */
    public static function name(): string;
}
