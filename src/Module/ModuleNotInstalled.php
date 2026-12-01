<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Module;

/**
 * Thrown by the SDK, locally and without a server call, when code asks for an optional module that
 * isn't installed (D6). Modules are never auto-installed.
 */
final class ModuleNotInstalled extends \LogicException
{
    public static function named(string $name): self
    {
        return new self("Module '{$name}' is not installed. Install it with `silokit module install {$name}` (privileged).");
    }
}
