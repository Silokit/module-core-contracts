<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Configuration;

use SiloKit\Contracts\Context\SiloContext;
use SiloKit\Contracts\Idempotency\IdempotencyKey;

/**
 * The sealed store's administrative side (D48 G3; operations getSecretStatus, setSecret, clearSecret):
 * an operator stores, replaces or removes a Silo's secret. Nothing here returns a value; module code
 * reads secrets only through `SiloKit\Contracts\Secrets\Secrets`.
 *
 * Policy on `secret` (attribute ref): READ for status(), CONFIGURE for set() and clear().
 */
interface SecretStore
{
    /** @return array<string, mixed> configuration/secret-status */
    public function status(SiloContext $context, string $ref): array;

    /**
     * Replacing a secret erases the old value; there is no rollback.
     *
     * @param array<string, mixed> $request configuration/set-secret-request
     * @return array<string, mixed> configuration/secret-status
     */
    public function set(SiloContext $context, #[\SensitiveParameter] array $request, IdempotencyKey $key): array;

    /** @param array<string, mixed> $request configuration/clear-secret-request @return array<string, mixed> configuration/secret-status */
    public function clear(SiloContext $context, array $request, IdempotencyKey $key): array;
}
