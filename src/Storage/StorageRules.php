<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Storage;

use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Error\ErrorCode;
use SiloKit\Contracts\Error\SiloKitException;
use SiloKit\Contracts\Identifier\Id;
use SiloKit\Contracts\Identifier\IdType;
use SiloKit\Contracts\Identifier\SiloId;
use SiloKit\Contracts\Time\Timestamp;

/**
 * The storage rules JSON Schema cannot express (contracts `conformance/README.md` storage.*, D44),
 * as pure functions, conformance-tested against `conformance/vectors/storage.json`.
 */
final class StorageRules
{
    /** D44 S3: a Silo's default size limit, 20 MiB. */
    public const DEFAULT_SIZE_LIMIT = 20 * 1024 * 1024;

    /** How many leading bytes sniff() needs. */
    public const SNIFF_BYTES = 16;

    /** @var array<string, string> types recognised from their first bytes (regex over lowercase hex) */
    private const SIGNATURES = [
        'image/png' => '^89504e470d0a1a0a',
        'image/jpeg' => '^ffd8ff',
        'image/gif' => '^47494638[79]61',
        'image/webp' => '^52494646[0-9a-f]{8}57454250', // RIFF, four size bytes, WEBP
        'application/pdf' => '^255044462d',
    ];

    private function __construct()
    {
    }

    /** Rule storage.path: built from ids only, never from anything the caller names. */
    public static function path(SiloId $silo, Id $objectId): string
    {
        if ($objectId->type !== IdType::StorageObject) {
            throw ContractViolation::validation('A storage path is built from a storage object id.');
        }

        return "silos/{$silo->value}/{$objectId->value}";
    }

    /** The type recognised from a file's first bytes (binary), or null. */
    public static function sniff(string $firstBytes): ?string
    {
        $hex = bin2hex(substr($firstBytes, 0, self::SNIFF_BYTES));
        foreach (self::SIGNATURES as $type => $signature) {
            if (preg_match("/{$signature}/", $hex) === 1) {
                return $type;
            }
        }

        return null;
    }

    /**
     * Rule storage.write: the content type stored, after the size limit, the caller's accepted list and
     * the sniffed type (either way: a recognised type must be declared as itself, and a sniffable
     * declared type must be recognised).
     *
     * @param list<string> $accepted
     * @throws ContractViolation VALIDATION_FAILED
     */
    public static function checkWrite(string $declared, array $accepted, string $firstBytes, int $sizeBytes, int $limitBytes): string
    {
        if ($sizeBytes > $limitBytes) {
            throw ContractViolation::validation("The file is larger than this Silo's limit of {$limitBytes} bytes.");
        }
        if (!\in_array($declared, $accepted, true)) {
            throw ContractViolation::validation("Files of type {$declared} are not accepted here.");
        }
        $found = self::sniff($firstBytes);
        if ((isset(self::SIGNATURES[$declared]) || $found !== null) && $found !== $declared) {
            throw ContractViolation::validation("The file's content is not {$declared}.");
        }

        return $declared;
    }

    /**
     * Rule storage.delete: the state a delete moves a stored object to.
     *
     * @throws SiloKitException INVALID_TRANSITION
     */
    public static function delete(string $status, ?Timestamp $retainUntil, Timestamp $now): string
    {
        if ($status !== 'stored') {
            throw new SiloKitException(ErrorCode::InvalidTransition, 'Only a stored object is deleted.');
        }
        if ($retainUntil !== null && $retainUntil->value > $now->value) {
            throw new SiloKitException(ErrorCode::InvalidTransition, "The object is retained until {$retainUntil}.");
        }

        return 'deleting';
    }

    /**
     * Rule storage.retention: retain_until only moves later, and never into the past.
     *
     * @throws ContractViolation VALIDATION_FAILED
     */
    public static function extendRetention(?Timestamp $current, Timestamp $requested, Timestamp $now): Timestamp
    {
        if ($requested->value <= $now->value) {
            throw ContractViolation::validation('A retention date is in the future.');
        }
        if ($current !== null && $requested->value < $current->value) {
            throw ContractViolation::validation("Retention is only extended; the object is already retained until {$current}.");
        }

        return $requested;
    }
}
