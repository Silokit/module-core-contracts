<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Configuration;

use SiloKit\Contracts\Context\SiloContext;
use SiloKit\Contracts\Database\WorkTransaction;
use SiloKit\Contracts\Idempotency\IdempotencyKey;

/**
 * A Silo's runtime settings (adoption track D38 T3.3, D48; rules configuration.*; operations listSettings,
 * getSetting, setSetting, clearSetting, rollbackSetting, listSettingVersions, listSettingOverrides). module-configuration
 * implements it; applications reach it through Core (`$kit->extension('configuration')->settings`).
 *
 * Definitions are declared at boot, never here. Core, the security module and money gates never read
 * settings (rule configuration.invariants). Arrays are contracts documents: configuration/setting,
 * configuration/version and the request documents.
 *
 * Places (D51): $scope is `<scope_type>:<id>`, a place inside the Silo such as `rank:park-station`. A
 * definition with that scope_type resolves through the place's own value first, then the Silo's; any other
 * definition resolves as the Silo. Requests carry an optional `scope`; versions count per (key, scope).
 *
 * Policy on `setting` (attributes key, owner, and scope for a place): READ for setting(), settings() and versions(); CONFIGURE
 * for changes. value() is for the application's own code and is not Policy-checked or audited.
 */
interface Settings
{
    /**
     * The resolved value (rule configuration.layers), cached for at most the configured staleness.
     *
     * @throws \SiloKit\Contracts\Error\SiloKitException RESOURCE_NOT_FOUND for an undefined key
     */
    public function value(SiloContext $context, string $key, ?string $scope = null): mixed;

    /** @return array<string, mixed> configuration/setting */
    public function setting(SiloContext $context, string $key, ?string $scope = null): array;

    /** @return list<array<string, mixed>> configuration/setting, by key */
    public function settings(SiloContext $context, ?string $scope = null): array;

    /** @return list<array<string, mixed>> configuration/version of the Silo layer, or of one place; newest first */
    public function versions(SiloContext $context, string $key, ?string $scope = null): array;

    /**
     * Every place in the Silo with its own value for $key.
     *
     * @return array<string, mixed> configuration/overrides
     * @throws \SiloKit\Contracts\Error\SiloKitException RESOURCE_NOT_FOUND for an undefined key, VALIDATION_FAILED for an unscoped one
     */
    public function overrides(SiloContext $context, string $key): array;

    /**
     * @param array<string, mixed> $request configuration/set-request
     * @return array<string, mixed> configuration/version
     * @throws \SiloKit\Contracts\Error\SiloKitException VALIDATION_FAILED, POLICY_DENIED (sensitive setting without an approved change)
     */
    public function set(SiloContext $context, array $request, IdempotencyKey $key): array;

    /** @param array<string, mixed> $request configuration/clear-request @return array<string, mixed> configuration/version */
    public function clear(SiloContext $context, array $request, IdempotencyKey $key): array;

    /**
     * set(), inside the caller's unit of work in the same Silo (D63): the version, audit record, event and idempotency
     * record are written through $tx and commit or roll back with the caller's own changes.
     *
     * @param array<string, mixed> $request configuration/set-request
     * @return array<string, mixed> configuration/version
     * @throws \SiloKit\Contracts\Error\SiloKitException as set(); VALIDATION_FAILED when $context is not $tx's Silo
     */
    public function setIn(WorkTransaction $tx, SiloContext $context, array $request, IdempotencyKey $key): array;

    /**
     * clear(), inside the caller's unit of work in the same Silo (D63).
     *
     * @param array<string, mixed> $request configuration/clear-request
     * @return array<string, mixed> configuration/version
     */
    public function clearIn(WorkTransaction $tx, SiloContext $context, array $request, IdempotencyKey $key): array;

    /** @param array<string, mixed> $request configuration/rollback-request @return array<string, mixed> configuration/version */
    public function rollback(SiloContext $context, array $request, IdempotencyKey $key): array;
}
