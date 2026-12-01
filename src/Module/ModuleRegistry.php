<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Module;

interface ModuleRegistry
{
    public function has(string $name): bool;

    /** @throws ModuleNotInstalled */
    public function extension(string $name): Extension;

    /** @return list<string> */
    public function installed(): array;
}
