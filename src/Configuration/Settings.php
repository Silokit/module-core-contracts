<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Configuration;

use SiloKit\Contracts\Context\SiloContext;
use SiloKit\Contracts\Idempotency\IdempotencyKey;

/**
 * A Silo's runtime settings (adoption track D38 T3.3, D48; rules configuration.*; operations listSettings,
 * getSetting, setSetting, clearSetting, rollbackSetting, listSettingVersions). module-configuration
 * implements it; applications reach it through Core (`$kit->extension('configuration')->settings`).
 *
 * Definitions are declared at boot, never here. Core, the security module and money gates never read
 * settings (rule configuration.invariants). Arrays are contracts documents: configuration/setting,
 * configuration/version and the request documents.
 *
 * Policy on `setting` (attributes key, owner): READ for setting(), settings() and versions(); CONFIGURE
 * for changes. value() is for the application's own code and is not Policy-checked or audited.
 */
interface Settings
{
    /**
     * The resolved value (rule configuration.layers), cached for at most the configured staleness.
     *
     * @throws \SiloKit\Contracts\Error\SiloKitException RESOURCE_NOT_FOUND for an undefined key
     */
    public function value(SiloContext $context, string $key): mixed;

    /** @return array<string, mixed> configuration/setting */
    public function setting(SiloContext $context, string $key): array;

    /** @return list<array<string, mixed>> configuration/setting, by key */
    public function settings(SiloContext $context): array;

    /** @return list<array<string, mixed>> configuration/version, newest first */
    public function versions(SiloContext $context, string $key): array;

    /**
     * @param array<string, mixed> $request configuration/set-request
     * @return array<string, mixed> configuration/version
     * @throws \SiloKit\Contracts\Error\SiloKitException VALIDATION_FAILED, POLICY_DENIED (sensitive setting without an approved change)
     */
    public function set(SiloContext $context, array $request, IdempotencyKey $key): array;

    /** @param array<string, mixed> $request configuration/clear-request @return array<string, mixed> configuration/version */
    public function clear(SiloContext $context, array $request, IdempotencyKey $key): array;

    /** @param array<string, mixed> $request configuration/rollback-request @return array<string, mixed> configuration/version */
    public function rollback(SiloContext $context, array $request, IdempotencyKey $key): array;
}
