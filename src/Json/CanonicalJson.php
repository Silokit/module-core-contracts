<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Json;

use SiloKit\Contracts\Error\ContractViolation;

/**
 * RFC 8785 (JCS) canonical JSON for the subset contracts allow: null, booleans, integers within
 * ±(2^53 − 1), strings, lists and objects. Floats are rejected (contracts never carry them).
 *
 * Objects are `\stdClass` or string-keyed arrays; a list is a PHP list. An empty PHP array is a
 * list, so pass `new \stdClass()` for an empty object. Decode inputs with `json_decode($json, false)`.
 */
final class CanonicalJson
{
    private const MAX_SAFE_INTEGER = 9_007_199_254_740_991;

    public static function encode(mixed $value): string
    {
        return match (true) {
            $value === null => 'null',
            $value === true => 'true',
            $value === false => 'false',
            \is_int($value) => self::integer($value),
            \is_string($value) => self::string($value),
            $value instanceof \stdClass => self::object(get_object_vars($value)),
            \is_array($value) && array_is_list($value) => '[' . implode(',', array_map(self::encode(...), $value)) . ']',
            \is_array($value) => self::object($value),
            default => throw ContractViolation::validation('Canonical JSON accepts no floats or other types.'),
        };
    }

    /** "sha256:" + hex SHA-256 of the canonical UTF-8 bytes. */
    public static function digest(mixed $value): string
    {
        return 'sha256:' . hash('sha256', self::encode($value));
    }

    private static function integer(int $value): string
    {
        if ($value > self::MAX_SAFE_INTEGER || $value < -self::MAX_SAFE_INTEGER) {
            throw ContractViolation::validation('Integer outside the interoperable JSON range.');
        }

        return (string) $value;
    }

    private static function string(string $value): string
    {
        if (!mb_check_encoding($value, 'UTF-8')) {
            throw ContractViolation::validation('Strings must be valid UTF-8.');
        }

        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS | JSON_THROW_ON_ERROR);
    }

    /** @param array<array-key, mixed> $members */
    private static function object(array $members): string
    {
        $keys = array_map('strval', array_keys($members));
        $values = array_combine($keys, array_values($members));
        // JCS sorts property names by UTF-16 code units.
        usort($keys, static fn (string $a, string $b): int => strcmp(self::utf16($a), self::utf16($b)));

        $parts = [];
        foreach ($keys as $key) {
            $parts[] = self::string($key) . ':' . self::encode($values[$key]);
        }

        return '{' . implode(',', $parts) . '}';
    }

    private static function utf16(string $key): string
    {
        if (!mb_check_encoding($key, 'UTF-8')) {
            throw ContractViolation::validation('Property names must be valid UTF-8.');
        }

        return mb_convert_encoding($key, 'UTF-16BE', 'UTF-8');
    }
}
