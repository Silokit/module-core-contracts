<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Application;

use SiloKit\Contracts\Error\ContractViolation;

/**
 * Rules application.* (D53, amendment v12.1.20): an application's own tables in the Silo databases. Mirrors
 * contracts `conformance/reference/rules.py` and is tested against `conformance/vectors/application.json`.
 * Core's migrator applies statementViolations() to every migration in namespace `app:<id>`, after its own
 * additive rules, and tableViolations() to the tables the migration leaves.
 */
final class ApplicationRules
{
    public const ID_PATTERN = '/^[a-z][a-z0-9_]{1,30}$/D';
    /** SiloKit's own prefix and its modules' names: an application id is never one, nor starts with one and `_`. */
    public const RESERVED_IDS = [
        'silokit', 'app', 'pg', 'core', 'agent', 'auth', 'backup', 'cache', 'channels', 'communication', 'communications',
        'configuration', 'content', 'context', 'conversation', 'database', 'deploy', 'disaster', 'domain', 'ecommerce',
        'evidence', 'gateway', 'gigs', 'infrastructure', 'launch', 'localization', 'memory', 'networking', 'observability',
        'platform', 'security', 'storage', 'workflow',
    ];
    /** Core functions an application migration may call, on its own tables. */
    public const CORE_FUNCTIONS = ['silokit_current_silo', 'silokit_protect_table', 'silokit_append_only', 'silokit_append_only_expires'];
    /** Rule application.append-only, expiry (D70): an expiring append-only table keeps its rows at least this long, in seconds. */
    public const APPEND_ONLY_MIN_KEEP = 7 * 86400;

    private const NAME = '((?:"[^"]+"|[A-Za-z_][\w$]*)(?:\.(?:"[^"]+"|[A-Za-z_][\w$]*))*)';
    private const FORBIDDEN_KINDS = ['SCHEMA', 'EXTENSION', 'ROLE'];
    private const KEYWORDS = ['DELETE', 'UPDATE', 'INSERT', 'CONFLICT', 'COMMIT', 'TABLE', 'ONLY', 'EACH', 'LATERAL', 'SELECT', 'ROW',
        'STATEMENT', 'CASCADE', 'SET', 'TRUNCATE', 'IF', 'COLUMN', 'SEQUENCE', 'TYPE', 'FUNCTION', 'ALL', 'NOT', 'ON', 'NULL', 'RESTRICT',
        'NO', 'ACTION', 'DEFAULT', 'VALUES', 'SCHEMA', 'INDEX', 'VIEW'];

    public static function checkId(string $id): string
    {
        if (preg_match(self::ID_PATTERN, $id) !== 1) {
            throw ContractViolation::validation('An application id is 2–31 lower-case letters, digits and underscores, starting with a letter.');
        }
        foreach (self::RESERVED_IDS as $reserved) {
            if ($id === $reserved || str_starts_with($id, $reserved . '_')) {
                throw ContractViolation::validation("The application id '{$id}' is reserved for SiloKit or a module.");
            }
        }

        return $id;
    }

    /**
     * What a migration's text does beyond the application's prefix (rule application.tables), as sorted
     * `reason:object` strings; empty when it conforms. Core's additive rules are checked separately.
     *
     * @return list<string>
     */
    public static function statementViolations(string $id, string $sql): array
    {
        $prefix = self::checkId($id) . '_';
        $text = (string) preg_replace('/^\s*--.*$/m', '', $sql);
        $found = [];
        preg_match_all('/\bCREATE\s+(?:OR\s+REPLACE\s+)?(?:UNIQUE\s+)?(?:TEMP(?:ORARY)?\s+)?'
            . '(MATERIALIZED\s+VIEW|TABLE|SEQUENCE|TYPE|DOMAIN|FUNCTION|PROCEDURE|TRIGGER|INDEX|VIEW|POLICY|SCHEMA|EXTENSION|ROLE)\s+'
            . '(?:CONCURRENTLY\s+)?(?:IF\s+NOT\s+EXISTS\s+)?' . self::NAME . '/i', $text, $creates, PREG_SET_ORDER);
        foreach ($creates as $m) {
            $kind = strtoupper((string) preg_replace('/\s+/', ' ', $m[1]));
            $name = self::object($m[2]);
            if (\in_array($kind, self::FORBIDDEN_KINDS, true)) {
                $found['forbidden:' . strtolower($kind)] = true;
            } elseif (!($kind === 'INDEX' && strtoupper($name) === 'ON') && !str_starts_with($name, $prefix)) {
                $found['prefix:' . $name] = true;
            }
        }
        preg_match_all('/(?=\b(ALTER\s+(?:TABLE|SEQUENCE|TYPE|FUNCTION|INDEX|VIEW)(?:\s+ONLY)?(?:\s+IF\s+EXISTS)?|INSERT\s+INTO|UPDATE|REFERENCES|ON|FROM|JOIN|INTO|EXECUTE\s+(?:FUNCTION|PROCEDURE))\s+'
            . self::NAME . ')/i', $text, $refs, PREG_SET_ORDER);
        foreach ($refs as $m) {
            $name = self::object($m[2]);
            if (!\in_array(strtoupper($name), self::KEYWORDS, true) && !\in_array($name, self::CORE_FUNCTIONS, true) && !str_starts_with($name, $prefix)) {
                $found['outside:' . $name] = true;
            }
        }
        preg_match_all("/\\b(silokit_protect_table|silokit_append_only_expires|silokit_append_only)\\s*\\(\\s*'([^']*)'/i", $text, $calls, PREG_SET_ORDER);
        foreach ($calls as $m) {
            if (!str_starts_with(self::object($m[2]), $prefix)) {
                $found['outside:' . self::object($m[2])] = true;
            }
        }
        preg_match_all('/\b(silokit_\w+)\s*\(/i', $text, $fns);
        foreach ($fns[1] as $fn) {
            if (!\in_array(strtolower($fn), self::CORE_FUNCTIONS, true)) {
                $found['outside:' . strtolower($fn)] = true;
            }
        }
        if (preg_match("/\\bset_config\\s*\\(\\s*'silokit\\.|\\bSET\\s+(?:LOCAL\\s+|SESSION\\s+)?silokit\\.|\\bRESET\\s+silokit\\./i", $text) === 1) {
            $found['outside:silokit.silo_id'] = true;
        }
        if (preg_match('/^\s*(GRANT|REVOKE)\b/im', $text) === 1) {
            $found['grant'] = true;
        }
        $out = array_keys($found);
        sort($out, SORT_STRING);

        return $out;
    }

    /**
     * `silokit_append_only_expires` on a table (D70): `keep` is at least 7 days, and a table already marked only
     * lengthens it ($oldKeep null when it is not marked yet). Periods in seconds.
     *
     * @throws ContractViolation VALIDATION_FAILED
     */
    public static function appendOnlyKeepChange(?int $oldKeep, int $newKeep): int
    {
        if ($newKeep < self::APPEND_ONLY_MIN_KEEP) {
            throw ContractViolation::validation('An expiring append-only table keeps its rows at least 7 days.');
        }
        if ($oldKeep !== null && $newKeep < $oldKeep) {
            throw ContractViolation::validation('An expiring append-only table\'s period can be lengthened, never shortened.');
        }

        return $newKeep;
    }

    /**
     * The append-only guard on DELETE (D70): only a row of a marked table, while Core's AppendOnlyExpiry has set
     * `silokit.expiring` to that table, and older than `keep` seconds. UPDATE and TRUNCATE are always refused.
     */
    public static function appendOnlyDeleteAllowed(bool $tableMarked, ?string $expiringTable, string $table, int $rowAge, ?int $keep): bool
    {
        return $tableMarked && $expiringTable === $table && $keep !== null && $rowAge > $keep;
    }

    /**
     * Every table with the application's prefix has `silo_id` and Core's forced isolation (rule
     * application.tables), as sorted `silo_id:<table>` / `unprotected:<table>` strings.
     *
     * @param list<array{table: string, silo_id: bool, protected: bool}> $tables
     * @return list<string>
     */
    public static function tableViolations(string $id, array $tables): array
    {
        $prefix = self::checkId($id) . '_';
        $found = [];
        foreach ($tables as $t) {
            if (!str_starts_with($t['table'], $prefix)) {
                continue;
            }
            if (!$t['silo_id']) {
                $found[] = 'silo_id:' . $t['table'];
            } elseif (!$t['protected']) {
                $found[] = 'unprotected:' . $t['table'];
            }
        }
        $found = array_values(array_unique($found));
        sort($found, SORT_STRING);

        return $found;
    }

    /**
     * An application event names it as producer and is not a SiloKit catalogue type (rule application.events).
     *
     * @param list<string> $catalogTypes
     */
    public static function checkEvent(string $id, string $eventType, string $producer, array $catalogTypes): void
    {
        self::checkId($id);
        if ($producer !== 'app:' . $id || \in_array($eventType, $catalogTypes, true) || preg_match('/^[A-Z][A-Za-z0-9]+$/D', $eventType) !== 1) {
            throw ContractViolation::validation('An application event has producer app:<id> and a type outside SiloKit\'s catalogue.');
        }
    }

    /** `public.x` is `x`; `t.col` is `t`; any other schema stays, so it fails the prefix. Lower-cased. */
    private static function object(string $name): string
    {
        preg_match_all('/"[^"]+"|[^.]+/', $name, $m);
        $parts = array_map(static fn (string $p): string => strtolower(trim($p, '"')), $m[0]);
        if (\count($parts) > 1 && $parts[0] === 'public') {
            array_shift($parts);
        }

        return $parts[0];
    }
}
