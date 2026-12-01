<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Module;

/**
 * The `security_scan_passed` guard of module installation (spec 5.5), implemented by module-security.
 * Scans the module's unpacked source. A scan is one control among several; it is not a sandbox.
 */
interface ModuleSecurityScan
{
    public function scan(string $name, string $version, string $sourceDirectory): ModuleScanResult;
}
