<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Secrets;

use SiloKit\Contracts\Identifier\SiloId;
use SiloKit\Contracts\Json\CanonicalJson;

/**
 * Rule configuration.secrets (D48) as pure functions, conformance-tested against
 * `conformance/vectors/configuration.json`: who may reveal what, and the sealed store's key derivation,
 * associated data and fingerprint.
 */
final class SecretRules
{
    public const REF = '/^vault:\/\/[A-Za-z0-9\/_.-]+$/D';

    private function __construct()
    {
    }

    public static function isRef(string $ref): bool
    {
        return preg_match(self::REF, $ref) === 1 && !str_contains($ref, '..');
    }

    /** A reference may be revealed only under a declared prefix, by whole path segments. @param list<string> $declared */
    public static function revealAllowed(array $declared, string $ref): bool
    {
        if (!self::isRef($ref)) {
            return false;
        }
        foreach ($declared as $prefix) {
            if ($ref === $prefix || str_starts_with($ref, rtrim($prefix, '/') . '/')) {
                return true;
            }
        }

        return false;
    }

    /** The sealed store's 32-byte key for one Silo (binary): HKDF-SHA256, empty salt. */
    public static function sealKey(#[\SensitiveParameter] string $master, SiloId $silo): string
    {
        return hash_hkdf('sha256', $master, 32, "silokit.configuration.secret.v1:{$silo->value}");
    }

    public static function associatedData(string $ref, SiloId $silo, string $keyId): string
    {
        return CanonicalJson::encode(['key_id' => $keyId, 'ref' => $ref, 'silo_id' => $silo->value]);
    }

    /** 16 hex characters that tell two values apart without revealing either. */
    public static function fingerprint(#[\SensitiveParameter] string $master, SiloId $silo, #[\SensitiveParameter] string $value): string
    {
        $key = hash_hkdf('sha256', $master, 32, "silokit.configuration.fingerprint.v1:{$silo->value}");
        try {
            return substr(hash_hmac('sha256', $value, $key), 0, 16);
        } finally {
            if (\function_exists('sodium_memzero')) {
                sodium_memzero($key);
            }
        }
    }
}
