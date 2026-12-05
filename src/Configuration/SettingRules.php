<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Configuration;

use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Identifier\SiloId;
use SiloKit\Contracts\Json\CanonicalJson;

/**
 * Rules configuration.key, definition, value and layers (D48), as pure functions, conformance-tested
 * against `conformance/vectors/configuration.json`. A definition is a contracts configuration/definition
 * document; a value is never coerced.
 */
final class SettingRules
{
    public const RESERVED_OWNERS = ['silokit', 'core', 'security', 'ledger', 'payment'];
    public const TYPES = ['integer', 'boolean', 'string', 'string_list', 'money', 'duration_seconds', 'secret_ref'];
    public const LAYERS = ['default', 'application', 'silo'];
    public const DEFAULT_MAX_STALENESS_SECONDS = 30;
    private const KEY = '/^[a-z][a-z0-9_]{0,31}(\.[a-z][a-z0-9_]{0,47}){1,3}$/D';
    private const VAULT_REF = '/^vault:\/\/[A-Za-z0-9\/_.-]+$/D';
    private const AMOUNT = '/^(0|[1-9][0-9]{0,17})$/D';
    /** The subset PCRE and ECMA-262 share: no lookaround or flags `(?`, no backreferences, `\k`, `\p` or `\b`. */
    private const SAFE_PATTERN = '/^(?!.*\(\?)(?!.*\\\\[1-9kpPbB])[^\n]{1,200}$/Du';

    private function __construct()
    {
    }

    /** Rule configuration.key: returns the owner (first segment). */
    public static function owner(string $key): string
    {
        if (\strlen($key) > 128 || preg_match(self::KEY, $key) !== 1) {
            throw ContractViolation::validation('A setting key is two to four lowercase dotted segments.');
        }
        $owner = explode('.', $key, 2)[0];
        if (\in_array($owner, self::RESERVED_OWNERS, true)) {
            throw ContractViolation::validation("Settings owned by '{$owner}' are reserved: Core invariants are never configured.");
        }

        return $owner;
    }

    /** Rule configuration.definition. @param array<string, mixed> $d */
    public static function checkDefinition(array $d): void
    {
        foreach (['key', 'type', 'description', 'default', 'overridable_at', 'sensitive'] as $field) {
            if (!\array_key_exists($field, $d)) {
                throw ContractViolation::validation("A setting definition needs {$field}.");
            }
        }
        self::owner((string) $d['key']);
        $t = $d['type'];
        if (!\in_array($t, self::TYPES, true) || !\is_array($d['overridable_at'])
            || array_diff($d['overridable_at'], ['application', 'silo']) !== [] || !\is_bool($d['sensitive'])) {
            throw ContractViolation::validation("Setting {$d['key']}: unknown type or layer.");
        }
        if ($t === 'integer' || $t === 'duration_seconds') {
            if (!\is_int($d['min'] ?? null) || !\is_int($d['max'] ?? null) || $d['min'] > $d['max'] || ($t === 'duration_seconds' && $d['min'] < 0)) {
                throw ContractViolation::validation("Setting {$d['key']}: min and max are integers in order.");
            }
        }
        if ($t === 'string') {
            if (!\is_int($d['max_length'] ?? null) || $d['max_length'] < 1 || $d['max_length'] > 1000) {
                throw ContractViolation::validation("Setting {$d['key']}: max_length is 1–1000.");
            }
            if (isset($d['pattern']) && (!\is_string($d['pattern']) || preg_match(self::SAFE_PATTERN, $d['pattern']) !== 1 || @preg_match(self::anchored($d['pattern']), '') === false)) {
                throw ContractViolation::validation("Setting {$d['key']}: the pattern uses only the portable subset.");
            }
            foreach ($d['enum'] ?? [] as $e) {
                if (!\is_string($e) || mb_strlen($e) > $d['max_length']) {
                    throw ContractViolation::validation("Setting {$d['key']}: every enum value fits max_length.");
                }
            }
        }
        if ($t === 'string_list' && (!\is_int($d['max_items'] ?? null) || !\is_int($d['item_max_length'] ?? null))) {
            throw ContractViolation::validation("Setting {$d['key']}: max_items and item_max_length are required.");
        }
        if ($t === 'money' && (!\is_string($d['currency'] ?? null) || self::amount($d['min_amount'] ?? null) > self::amount($d['max_amount'] ?? null))) {
            throw ContractViolation::validation("Setting {$d['key']}: a currency and amounts in order.");
        }
        if ($t === 'secret_ref' && isset($d['ref_prefix']) && (!\is_string($d['ref_prefix']) || preg_match(self::VAULT_REF, $d['ref_prefix']) !== 1)) {
            throw ContractViolation::validation("Setting {$d['key']}: ref_prefix is a vault reference.");
        }
        self::checkValue($d, $d['default']);
    }

    /**
     * Rule configuration.value: the value exactly as the definition allows, never coerced.
     *
     * @param array<string, mixed> $d
     */
    public static function checkValue(array $d, mixed $v): mixed
    {
        $ok = match ($d['type']) {
            'integer', 'duration_seconds' => \is_int($v) && $v >= $d['min'] && $v <= $d['max'],
            'boolean' => \is_bool($v),
            'string' => \is_string($v) && mb_check_encoding($v, 'UTF-8') && mb_strlen($v) <= $d['max_length']
                && (!isset($d['enum']) || \in_array($v, $d['enum'], true))
                && (!isset($d['pattern']) || preg_match(self::anchored($d['pattern']), $v) === 1),
            'string_list' => \is_array($v) && array_is_list($v) && \count($v) <= $d['max_items']
                && \count(array_unique(array_map(static fn ($i) => \is_string($i) ? $i : '', $v))) === \count($v)
                && array_filter($v, static fn ($i): bool => !\is_string($i) || $i === '' || mb_strlen($i) > $d['item_max_length']) === [],
            'money' => \is_array($v) && self::sameKeys($v, ['amount', 'currency']) && $v['currency'] === $d['currency']
                && self::amountOrNull($v['amount']) !== null
                && self::amount($v['amount']) >= self::amount($d['min_amount']) && self::amount($v['amount']) <= self::amount($d['max_amount']),
            'secret_ref' => \is_string($v) && preg_match(self::VAULT_REF, $v) === 1 && !str_contains($v, '..')
                && (!isset($d['ref_prefix']) || $v === $d['ref_prefix'] || str_starts_with($v, rtrim($d['ref_prefix'], '/') . '/')),
            default => false,
        };
        if (!$ok) {
            throw ContractViolation::validation("That value does not fit setting {$d['key']}.");
        }

        return $v;
    }

    /**
     * Rule configuration.layers: the most specific layer the definition lets override whose value still
     * fits it; otherwise the default.
     *
     * @param array<string, mixed> $d
     * @param array{application?: mixed, silo?: mixed} $layers null: no value at that layer
     * @return array{0: mixed, 1: string} value, source layer
     */
    public static function resolve(array $d, array $layers): array
    {
        foreach (['silo', 'application'] as $layer) {
            $v = $layers[$layer] ?? null;
            if ($v === null || !\in_array($layer, $d['overridable_at'], true)) {
                continue;
            }
            try {
                return [self::checkValue($d, $v), $layer];
            } catch (ContractViolation) {
                continue;
            }
        }

        return [$d['default'], 'default'];
    }

    /** Rule configuration.sensitive: the digest an approved change of type `configuration` is bound to. */
    public static function changeDigest(SiloId $silo, string $key, mixed $value): string
    {
        return CanonicalJson::digest(['key' => $key, 'silo_id' => $silo->value, 'value' => $value]);
    }

    private static function anchored(string $pattern): string
    {
        return "\x01^(?:" . $pattern . ")$\x01Du";
    }

    private static function sameKeys(array $v, array $keys): bool
    {
        $k = array_keys($v);
        sort($k);

        return $k === $keys;
    }

    private static function amountOrNull(mixed $v): ?int
    {
        return \is_string($v) && preg_match(self::AMOUNT, $v) === 1 ? (int) $v : null;
    }

    private static function amount(mixed $v): int
    {
        return self::amountOrNull($v) ?? throw ContractViolation::validation('An amount is a minor-unit string.');
    }
}
