<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Audit;

use SiloKit\Contracts\Json\CanonicalJson;

/**
 * Contract rule `audit.chain`: each record's `hash` is the canonical digest of the record without
 * `hash`; `previous_hash` links to the prior record; sequences are contiguous. A chain alone can't
 * reveal a removed tail, so verify against a trusted signed checkpoint.
 */
final class AuditChain
{
    /** @param array<string, mixed> $recordWithoutHash */
    public static function hash(array $recordWithoutHash): string
    {
        unset($recordWithoutHash['hash']);

        return CanonicalJson::digest($recordWithoutHash);
    }

    /**
     * @param list<array<string, mixed>> $records ordered by sequence; sequence is a decimal string
     * @param array{sequence: string, head_hash: string}|null $checkpoint
     */
    public static function verify(array $records, ?array $checkpoint = null): bool
    {
        $previous = null;
        $sequence = null;
        foreach ($records as $record) {
            if (!\is_string($record['hash'] ?? null) || !hash_equals(self::hash($record), $record['hash'])) {
                return false;
            }
            if (($record['previous_hash'] ?? null) !== $previous) {
                return false;
            }
            $current = (string) $record['sequence'];
            if ($sequence !== null && bccomp($current, bcadd($sequence, '1', 0), 0) !== 0) {
                return false;
            }
            $previous = $record['hash'];
            $sequence = $current;
        }

        if ($checkpoint !== null) {
            foreach ($records as $record) {
                if ((string) $record['sequence'] === $checkpoint['sequence']) {
                    return hash_equals($checkpoint['head_hash'], $record['hash']);
                }
            }

            return false;
        }

        return true;
    }
}
