<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Identity;

/**
 * Rule identity.erasure (D68; contracts reference `person_erasure_order`, `erasure_status`, `erasure_overdue`).
 */
final class ErasureRules
{
    /** In the order they are checked, after ERASURE_UNAVAILABLE and FINANCIAL_ENFORCEMENT_UNAVAILABLE. */
    public const GUARDS = ['person_not_erased', 'no_unsettled_funds', 'no_open_disputes', 'no_legal_holds', 'retention_plan'];
    public const FUNDS = ['wallet_minor', 'open_escrows', 'unsettled_shares', 'payouts_in_flight', 'open_receivables'];
    public const OVERDUE_SECONDS = 86400;
    public const OVERDUE_SIGNAL = 'identity.erasure_overdue';

    /** @param array<string, int> $position the FUNDS of one PERSONA in one Silo */
    public static function personaHasUnsettledFunds(array $position): bool
    {
        foreach (self::FUNDS as $k) {
            if (($position[$k] ?? 0) !== 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * The order: ['error' => code, 'guard' => ?name] or ['tombstones' => [['scope', 'silo_id'], …]], the Hub's first,
     * then one per Silo with a PERSONA (any status), by Silo id.
     *
     * @param array<string, mixed> $case as the contracts vectors: modules, money_module_installed, financial_position,
     *     person_status, person_holds, silos (silo_id, legal_hold, personas: position, open_disputes), retention_plan_ref
     * @return array<string, mixed>
     */
    public static function order(array $case): array
    {
        foreach ($case['modules'] as $m) {
            if ($m['personal_data'] && !$m['eraser']) {
                return ['error' => 'ERASURE_UNAVAILABLE', 'guard' => null];
            }
        }
        if ($case['money_module_installed'] && !$case['financial_position']) {
            return ['error' => 'FINANCIAL_ENFORCEMENT_UNAVAILABLE', 'guard' => null];
        }
        $silos = array_values(array_filter($case['silos'], static fn (array $s): bool => $s['personas'] !== []));
        $personas = array_merge(...array_map(static fn (array $s): array => $s['personas'], $silos ?: [['personas' => []]]));
        $checks = [
            'person_not_erased' => $case['person_status'] !== 'erased',
            'no_unsettled_funds' => array_filter($personas, static fn (array $p): bool => self::personaHasUnsettledFunds($p['position'])) === [],
            'no_open_disputes' => array_filter($personas, static fn (array $p): bool => $p['open_disputes'] > 0) === [],
            'no_legal_holds' => array_filter($case['person_holds'], static fn (array $h): bool => $h['released_at'] === null) === []
                && array_filter($silos, static fn (array $s): bool => (bool) $s['legal_hold']) === [],
            'retention_plan' => trim((string) $case['retention_plan_ref']) !== '',
        ];
        foreach (self::GUARDS as $guard) {
            if (!$checks[$guard]) {
                return ['error' => 'INVALID_TRANSITION', 'guard' => $guard];
            }
        }
        $ids = array_values(array_unique(array_map(static fn (array $s): string => $s['silo_id'], $silos)));
        sort($ids, SORT_STRING);

        return ['tombstones' => [['scope' => 'hub', 'silo_id' => null], ...array_map(static fn (string $s): array => ['scope' => 'silo', 'silo_id' => $s], $ids)]];
    }

    /** @param list<array{applied_at: ?string}> $tombstones */
    public static function status(array $tombstones): string
    {
        foreach ($tombstones as $t) {
            if ($t['applied_at'] === null) {
                return 'ordered';
            }
        }

        return 'applied';
    }

    public static function overdue(int $orderedAt, int $now, string $status): bool
    {
        return $status === 'ordered' && $now - $orderedAt >= self::OVERDUE_SECONDS;
    }
}
