<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Module;

/**
 * A module's service provider (v12.1.1 §14; D36). Declared in the module's composer.json as
 * `extra.silokit.provider`; Core finds it after `composer install`, checks the module's manifest
 * against silokit.yaml, and boots providers in dependency order.
 */
interface Provider
{
    /** The module's registry name; equals its manifest name. */
    public static function name(): string;

    /** @return list<string> modules that, when installed, must boot first */
    public static function after(): array;

    public static function boot(Services $services): Extension;
}
