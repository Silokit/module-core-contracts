<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Lifecycle;

/**
 * Handwritten Foundation v1 lifecycles, mirroring contracts 0.2.0 `state-machines/` (and `policy-document`, D38 T1.2; `storage-object`, D44; `message`, D46;
 * `challenge`, `session`, `account-recovery`, D52; `passkey`, D65).
 * Conformance tests compare every state, guard and transition with the pinned contracts.
 * Domain, deployment, gig and sensitive-change lifecycles arrive with their gates.
 */
final class Machines
{
    private const NO_FUNDS = ['no_collected_funds'];
    private const ESCROW_CANCEL = ['no_collected_funds', 'no_unknown_funding_outcome'];
    private const LEG_DONE = ['outcome_confirmed', 'terminal_rule'];
    private const F3_ZERO = ['held_equals_zero', 'nothing_released_or_refunded', 'compensating_journal'];
    private const F3_TERMINAL = ['held_equals_zero', 'terminal_rule', 'compensating_journal'];
    private const MONEY_OUT = ['policy_allow', 'operation_evidence', 'no_active_freeze', 'not_in_recovery_pause'];
    private const PROVIDER_CALL = ['reservation_committed_before_provider_call', 'recheck_freeze'];
    private const DELETE = ['no_unsettled_funds', 'no_open_disputes', 'no_legal_holds', 'retention_plan', 'tombstone_durable'];

    /** @return array<string, StateMachine> */
    public static function all(): array
    {
        $all = [];
        foreach (['silo', 'idempotency-record', 'module-installation', 'outbox-message', 'freeze', 'order', 'escrow',
            'escrow-leg', 'dispute', 'payment-intent', 'refund', 'payout', 'provider-reversal', 'webhook-event', 'policy-document', 'storage-object', 'message', 'inbound-message', 'split-share', 'payer-account',
            'challenge', 'session', 'account-recovery', 'passkey'] as $name) {
            $all[$name] = self::get($name);
        }

        return $all;
    }

    public static function get(string $name): StateMachine
    {
        return match ($name) {
            'silo' => self::m('silo', '0.2.0', 'provisioning', ['deleted'],
                ['provisioning', 'active', 'provisioning_failed', 'deleting', 'suspended', 'migrating', 'deleted'], [
                    ['provisioning', 'active', 'provisioned', 'contract-author'],
                    ['provisioning', 'provisioning_failed', 'failed', 'contract-author'],
                    ['provisioning_failed', 'provisioning', 'retry', 'contract-author'],
                    ['provisioning_failed', 'deleting', 'abandon', 'contract-author'],
                    ['active', 'suspended', 'suspend', 'approved'],
                    ['suspended', 'active', 'reactivate', 'approved'],
                    ['active', 'migrating', 'migration_cutover_started', 'contract-author'],
                    ['migrating', 'active', 'migration_finished_or_rolled_back', 'contract-author', ['single_writable_primary', 'reconciled']],
                    ['active', 'deleting', 'deletion_authorized', 'amended:F5', self::DELETE],
                    ['suspended', 'deleting', 'deletion_authorized', 'amended:F5', self::DELETE],
                    ['deleting', 'deleted', 'deletion_applied', 'amended:F5'],
                ]),
            'idempotency-record' => self::m('idempotency-record', '1.0.0-rc.1', 'in_progress', ['completed', 'failed_final'],
                ['in_progress', 'completed', 'failed_final', 'needs_reconciliation'], [
                    ['in_progress', 'completed', 'succeeded', 'contract-author'],
                    ['in_progress', 'failed_final', 'final_failure', 'contract-author', ['proven_no_effect']],
                    ['in_progress', 'needs_reconciliation', 'interrupted', 'contract-author'],
                    ['needs_reconciliation', 'completed', 'reconciled', 'contract-author'],
                    ['needs_reconciliation', 'failed_final', 'reconciled', 'contract-author', ['proven_no_effect']],
                ]),
            'module-installation' => self::m('module-installation', '1.0.0-rc.3', 'requested', ['rejected'],
                ['requested', 'validating', 'rejected', 'installed', 'enabled', 'disabled'], [
                    ['requested', 'validating', 'validate', 'contract-author', ['policy_allow']],
                    ['validating', 'rejected', 'validation_failed', 'contract-author'],
                    ['validating', 'installed', 'validated', 'contract-author', ['signature', 'approved_source', 'pinned_version', 'compatible', 'no_cycles', 'security_scan_passed']],
                    ['installed', 'enabled', 'enable', 'contract-author'],
                    ['disabled', 'enabled', 'enable', 'contract-author'],
                    ['enabled', 'disabled', 'disable', 'contract-author', ['module_is_not_mandatory']],
                ]),
            'outbox-message' => self::m('outbox-message', '1.0.0-rc.1', 'pending', ['published'],
                ['pending', 'publishing', 'published', 'dead_lettered'], [
                    ['pending', 'publishing', 'claimed', 'contract-author'],
                    ['publishing', 'published', 'broker_ack', 'contract-author'],
                    ['publishing', 'pending', 'retry_or_lease_expired', 'contract-author'],
                    ['publishing', 'dead_lettered', 'attempts_exhausted', 'contract-author'],
                    ['dead_lettered', 'pending', 'operator_replay', 'contract-author', ['policy_allow', 'audit_record']],
                ]),
            'freeze' => self::m('freeze', '0.2.0', 'active', ['lifted'], ['active', 'review_overdue', 'lifted'], [
                ['active', 'review_overdue', 'deadline_missed', 'approved', ['escalate']],
                ['active', 'lifted', 'lift', 'approved', ['reverser_has_authority', 'reverser_not_subject']],
                ['review_overdue', 'lifted', 'lift', 'approved', ['reverser_has_authority', 'reverser_not_subject']],
            ]),
            'order' => self::m('order', '1.0.0-rc.3', 'created', ['completed', 'cancelled'],
                ['created', 'awaiting_payment', 'cancelled', 'paid', 'shipped', 'delivered', 'confirmed', 'completed'], [
                    ['created', 'awaiting_payment', 'checkout', 'contract-author'],
                    ['created', 'cancelled', 'cancel', 'contract-author', self::NO_FUNDS],
                    ['awaiting_payment', 'cancelled', 'cancel', 'contract-author', self::NO_FUNDS],
                    ['awaiting_payment', 'paid', 'payment_verified', 'contract-author'],
                    ['paid', 'delivered', 'delivered', 'contract-author'],
                    ['paid', 'shipped', 'shipped', 'contract-author'],
                    ['shipped', 'delivered', 'delivered', 'contract-author'],
                    ['shipped', 'cancelled', 'fully_refunded_or_reversed', 'contract-author'],
                    ['delivered', 'confirmed', 'confirmed', 'contract-author'],
                    ['confirmed', 'completed', 'settlement_finished', 'contract-author'],
                    ['paid', 'cancelled', 'fully_refunded_or_reversed', 'contract-author'],
                    ['delivered', 'cancelled', 'fully_refunded_or_reversed', 'contract-author'],
                    ['confirmed', 'cancelled', 'fully_refunded_or_reversed', 'contract-author'],
                ]),
            'escrow' => self::escrow(),
            'escrow-leg' => self::m('escrow-leg', '1.0.0-rc.2', 'approved', ['succeeded', 'cancelled'],
                ['approved', 'suspended', 'cancelled', 'submitted', 'succeeded', 'failed', 'unknown'], [
                    ['approved', 'suspended', 'dispute_opened', 'contract-author'],
                    ['suspended', 'approved', 'reauthorized', 'contract-author'],
                    ['approved', 'cancelled', 'cancel', 'contract-author'],
                    ['suspended', 'cancelled', 'cancel', 'contract-author'],
                    ['approved', 'submitted', 'submit', 'contract-author'],
                    ['submitted', 'succeeded', 'confirmed', 'contract-author'],
                    ['submitted', 'failed', 'failure_confirmed', 'contract-author'],
                    ['submitted', 'unknown', 'timeout', 'contract-author'],
                    ['unknown', 'succeeded', 'reconciled', 'contract-author'],
                    ['unknown', 'failed', 'reconciled', 'contract-author'],
                    ['failed', 'cancelled', 'abandon', 'contract-author'],
                ]),
            'dispute' => self::m('dispute', '1.0.0-rc.2', 'open', ['resolved', 'withdrawn'], ['open', 'under_resolution', 'resolved', 'withdrawn'], [
                ['open', 'under_resolution', 'start', 'contract-author'],
                ['under_resolution', 'resolved', 'decide', 'contract-author'],
                ['open', 'withdrawn', 'withdraw', 'amended:F9'],
                ['under_resolution', 'withdrawn', 'withdraw', 'amended:F9'],
            ]),
            'payment-intent' => self::m('payment-intent', '0.6.0', 'created', ['verified', 'failed', 'cancelled', 'expired'],
                ['created', 'pending', 'cancelled', 'expired', 'verified', 'failed', 'unknown'], [
                    ['created', 'pending', 'submitted', 'contract-author'],
                    ['created', 'cancelled', 'cancel', 'contract-author', self::NO_FUNDS],
                    ['pending', 'cancelled', 'cancel', 'contract-author', self::NO_FUNDS],
                    ['created', 'expired', 'expire', 'contract-author', self::NO_FUNDS],
                    ['pending', 'expired', 'expire', 'contract-author', self::NO_FUNDS],
                    ['pending', 'verified', 'collection_confirmed', 'contract-author', ['funding_evidence']],
                    ['pending', 'failed', 'failure_confirmed', 'contract-author'],
                    ['pending', 'unknown', 'timeout', 'contract-author'],
                    ['unknown', 'verified', 'reconciled', 'contract-author', ['funding_evidence']],
                    ['unknown', 'failed', 'reconciled', 'contract-author'],
                    ['unknown', 'pending', 'reconciled_still_pending', 'contract-author'],
                ]),
            'refund' => self::moneyOut('refund', 'authorized', 'authorized'),
            'payout' => self::moneyOut('payout', 'reserved', 'reserved'),
            'provider-reversal' => self::m('provider-reversal', '1.0.0-rc.2', 'notified', ['confirmed', 'rejected'], ['notified', 'confirmed', 'rejected'], [
                ['notified', 'confirmed', 'provider_confirmed', 'amended:F3', ['compensating_journal']],
                ['notified', 'rejected', 'provider_rejected', 'amended:F3', ['unblock']],
            ]),
            'policy-document' => self::m('policy-document', '1.0.0-rc.4', 'proposed', ['superseded', 'rejected'],
                ['proposed', 'active', 'superseded', 'rejected'], [
                    ['proposed', 'active', 'activate', 'contract-author', ['change_authorized_for_digest', 'version_above_active', 'replaces_active_in_same_transaction']],
                    ['proposed', 'rejected', 'reject', 'contract-author'],
                    ['active', 'superseded', 'supersede', 'contract-author', ['replacement_activated_in_same_transaction']],
                ]),
            // D56: a payee's share of a split collection, the payee's money at the provider.
            'split-share' => self::m('split-share', '0.6.0', 'pending', ['settled', 'reversed', 'cancelled'],
                ['pending', 'held', 'releasing', 'settling', 'settled', 'reversing', 'reversed', 'cancelled'], [
                    ['pending', 'held', 'collected', 'approved', ['share_has_hold', 'provider_holds_and_releases_by_api']],
                    ['pending', 'settling', 'collected', 'approved', ['share_without_hold_or_provider_cannot_hold']],
                    ['pending', 'cancelled', 'intent_failed_cancelled_or_expired', 'approved'],
                    ['held', 'releasing', 'release', 'approved', ['operator_policy_release', 'no_freeze_on_payee']],
                    ['releasing', 'settling', 'release_accepted', 'approved'],
                    ['releasing', 'held', 'release_refused', 'approved', ['definite_refusal']],
                    ['settling', 'settled', 'paid_out', 'approved'],
                    ['held', 'reversing', 'refund', 'approved', ['operator_policy_refund']],
                    ['reversing', 'reversed', 'refund_succeeded', 'approved'],
                    ['reversing', 'held', 'refund_failed', 'approved', ['definite_failure']],
                ]),
            // D75: a PERSONA's link to an account they hold at a provider; the money and balance stay there.
            'payer-account' => self::m('payer-account', '0.6.0', 'linking', ['refused', 'unlinked'], ['linking', 'linked', 'refused', 'unlinked'], [
                ['linking', 'linked', 'link_confirmed', 'approved', ['provider_api_confirms_link', 'one_linked_per_provider']],
                ['linking', 'refused', 'link_refused', 'approved'],
                ['linked', 'unlinked', 'unlink', 'approved', ['person_or_erasure']],
            ]),
            'storage-object' => self::m('storage-object', '0.1.0', 'stored', ['deleted'], ['stored', 'deleting', 'deleted'], [
                ['stored', 'deleting', 'delete', 'contract-author', ['not_retained']],
                ['deleting', 'deleted', 'content_removed', 'contract-author', ['provider_confirmed_removal']],
            ]),
            'inbound-message' => self::m('inbound-message', '0.2.0', 'received', ['handled', 'capped', 'failed'],
                ['received', 'handed_on', 'retrying', 'handled', 'capped', 'failed'], [
                    ['received', 'capped', 'over_flood_cap', 'contract-author'],
                    ['received', 'handed_on', 'claim', 'contract-author', ['first_open_message_of_sender', 'under_flood_cap']],
                    ['handed_on', 'handled', 'handler_returned', 'contract-author'],
                    ['handed_on', 'retrying', 'handler_failed', 'contract-author', ['attempts_left']],
                    ['handed_on', 'failed', 'handler_failed', 'contract-author', ['no_attempts_left']],
                    ['handed_on', 'failed', 'cannot_open', 'contract-author'],
                    ['retrying', 'handed_on', 'claim', 'contract-author', ['due']],
                ]),
            'message' => self::m('message', '0.4.0', 'queued', ['sent', 'given_up', 'expired', 'suppressed', 'dropped'],
                ['queued', 'sending', 'retrying', 'sent', 'given_up', 'expired', 'suppressed', 'dropped'], [
                    ['queued', 'sending', 'claim', 'contract-author', ['not_expired', 'under_daily_cap']],
                    ['queued', 'suppressed', 'over_cap', 'contract-author'],
                    ['queued', 'expired', 'expire', 'contract-author'],
                    ['queued', 'dropped', 'drop', 'contract-author'],
                    ['sending', 'sent', 'provider_accepted', 'contract-author'],
                    ['sending', 'retrying', 'provider_failed', 'contract-author', ['attempts_left']],
                    ['sending', 'given_up', 'provider_failed', 'contract-author', ['no_attempts_left']],
                    ['sending', 'given_up', 'window_closed', 'contract-author', ['whatsapp_free_form']],
                    ['sending', 'given_up', 'recipient_unavailable', 'contract-author', ['person_addressed']],
                    ['sending', 'dropped', 'cannot_open', 'contract-author'],
                    ['retrying', 'sending', 'claim', 'contract-author', ['not_expired', 'due']],
                    ['retrying', 'expired', 'expire', 'contract-author'],
                    ['retrying', 'dropped', 'drop', 'contract-author'],
                ]),
            'webhook-event' => self::m('webhook-event', '0.4.0', 'received', ['applied', 'duplicate_ignored', 'recorded_no_effect'],
                ['received', 'verified', 'quarantined', 'applied', 'duplicate_ignored', 'recorded_no_effect'], [
                    ['received', 'verified', 'all_checks_passed', 'contract-author'],
                    ['received', 'quarantined', 'check_failed', 'contract-author'],
                    ['verified', 'applied', 'effect_committed', 'contract-author'],
                    ['verified', 'duplicate_ignored', 'duplicate', 'contract-author'],
                    ['verified', 'recorded_no_effect', 'stale_or_informational', 'contract-author'],
                    ['quarantined', 'received', 'operator_reprocess', 'contract-author', ['policy_allow', 'all_checks_rerun']],
                ]),
            'challenge' => self::m('challenge', '0.5.0', 'issued', ['verified', 'failed', 'expired'],
                ['issued', 'verified', 'failed', 'expired'], [
                    ['issued', 'verified', 'verify', 'contract-author', ['code_matches', 'not_expired']],
                    ['issued', 'failed', 'verify', 'contract-author', ['code_wrong', 'no_attempts_left']],
                    ['issued', 'expired', 'expire', 'contract-author', ['past_expires_at']],
                ]),
            'session' => self::m('session', '0.5.0', 'pending_confirmation', ['revoked', 'expired'],
                ['pending_confirmation', 'active', 'revoked', 'expired'], [
                    ['pending_confirmation', 'active', 'answered_yes', 'contract-author', ['answered_from_trusted_session']],
                    ['pending_confirmation', 'active', 'start', 'contract-author', ['device_trusted_or_mode_notify']],
                    ['pending_confirmation', 'revoked', 'answered_no', 'contract-author'],
                    ['pending_confirmation', 'expired', 'expire', 'contract-author'],
                    ['active', 'revoked', 'revoke', 'contract-author'],
                    ['active', 'expired', 'expire', 'contract-author', ['past_expires_at']],
                ]),
            'account-recovery' => self::m('account-recovery', '0.5.0', 'requested', ['completed', 'rejected', 'expired'],
                ['requested', 'awaiting_email', 'awaiting_proof', 'awaiting_approval', 'ready', 'completed', 'rejected', 'expired'], [
                    ['requested', 'awaiting_email', 'start_self_service', 'contract-author', ['recovery_email_matches']],
                    ['requested', 'awaiting_approval', 'start_attested', 'contract-author', ['requester_holds_attester_role', 'evidence_present']],
                    ['awaiting_email', 'awaiting_proof', 'email_proved', 'contract-author', ['recovery_grant_consumed']],
                    ['awaiting_proof', 'ready', 'proof_accepted', 'contract-author'],
                    ['awaiting_proof', 'rejected', 'proof_refused', 'contract-author'],
                    ['awaiting_approval', 'ready', 'approve', 'contract-author', ['approver_is_not_requester', 'approver_holds_approver_role', 'before_deadline']],
                    ['awaiting_approval', 'rejected', 'reject', 'contract-author', ['approver_is_not_requester']],
                    ['awaiting_email', 'expired', 'expire', 'contract-author', ['past_deadline']],
                    ['awaiting_proof', 'expired', 'expire', 'contract-author', ['past_deadline']],
                    ['awaiting_approval', 'expired', 'expire', 'contract-author', ['past_deadline']],
                    ['ready', 'completed', 'complete', 'contract-author', ['new_phone_grant_consumed', 'new_phone_unbound']],
                    ['ready', 'expired', 'expire', 'contract-author', ['past_deadline']],
                ]),
            'passkey' => self::m('passkey', '0.5.0', 'active', ['revoked'], ['active', 'suspended', 'revoked'], [
                    ['active', 'suspended', 'counter_regressed', 'contract-author', ['passkey_counter_clone_suspected']],
                    ['active', 'revoked', 'revoke', 'contract-author', ['holder_passkey_grant_or_operator_revoke']],
                    ['suspended', 'revoked', 'revoke', 'contract-author', ['holder_passkey_grant_or_operator_revoke']],
                ]),
            default => throw new \InvalidArgumentException("Unknown or not-yet-supported lifecycle '{$name}'."),
        };
    }

    private static function escrow(): StateMachine
    {
        $t = [
            ['CREATED', 'FUNDING_PENDING', 'funding_initiated', 'approved'],
        ];
        foreach (['CREATED', 'FUNDING_PENDING', 'FUNDING_FAILED'] as $from) {
            $t[] = [$from, 'CANCELLED', 'cancel', 'approved', self::ESCROW_CANCEL];
        }
        foreach (['CREATED', 'FUNDING_PENDING', 'FUNDING_FAILED'] as $from) {
            $t[] = [$from, 'EXPIRED', 'expire', 'approved', self::ESCROW_CANCEL];
        }
        array_push($t,
            ['FUNDING_PENDING', 'FUNDING_FAILED', 'funding_failed', 'approved', ['provider_failure_confirmed']],
            ['FUNDING_FAILED', 'FUNDING_PENDING', 'funding_retried', 'approved', ['same_escrow']],
            ['FUNDING_PENDING', 'FUNDED', 'funding_verified', 'approved', ['funding_evidence']],
            ['FUNDED', 'HELD', 'hold_posted', 'approved', ['ledger_hold_journal']],
            ['HELD', 'RELEASE_PENDING', 'release_started', 'approved', ['release_evidence', 'no_active_freeze', 'sufficient_unblocked_held']],
            ['HELD', 'REFUND_PENDING', 'refund_started', 'approved', ['refund_authorized', 'sufficient_unblocked_held']],
            ['HELD', 'DISPUTED', 'dispute_opened', 'approved'],
            ['RELEASE_PENDING', 'DISPUTED', 'dispute_opened', 'approved', ['leg_cancellation_or_non_submission_confirmed']],
            ['REFUND_PENDING', 'DISPUTED', 'dispute_opened', 'approved', ['leg_cancellation_or_non_submission_confirmed']],
            ['DISPUTED', 'RESOLUTION_PENDING', 'resolution_started', 'approved'],
            ['RESOLUTION_PENDING', 'RELEASE_PENDING', 'resolution_approved', 'approved', ['approved_resolution']],
            ['RESOLUTION_PENDING', 'REFUND_PENDING', 'resolution_approved', 'approved', ['approved_resolution']],
            ['RELEASE_PENDING', 'HELD', 'leg_settled_or_failed', 'approved', ['outcome_confirmed', 'held_greater_than_zero']],
            ['REFUND_PENDING', 'HELD', 'leg_settled_or_failed', 'approved', ['outcome_confirmed', 'held_greater_than_zero']],
            ['RELEASE_PENDING', 'RELEASED', 'leg_succeeded', 'approved', self::LEG_DONE],
            ['REFUND_PENDING', 'REFUNDED', 'leg_succeeded', 'approved', self::LEG_DONE],
            ['RELEASE_PENDING', 'SETTLED_SPLIT', 'leg_succeeded', 'approved', self::LEG_DONE],
            ['REFUND_PENDING', 'SETTLED_SPLIT', 'leg_succeeded', 'approved', self::LEG_DONE],
            ['DISPUTED', 'HELD', 'dispute_withdrawn', 'amended:F9', ['withdrawal_authorized', 'suspended_legs_need_new_authorization']],
            ['RESOLUTION_PENDING', 'HELD', 'dispute_withdrawn', 'amended:F9', ['withdrawal_authorized', 'suspended_legs_need_new_authorization']],
        );
        foreach (['FUNDED', 'HELD', 'DISPUTED', 'RESOLUTION_PENDING'] as $from) {
            $t[] = [$from, 'REVERSED', 'reversal_confirmed', 'amended:F3', self::F3_ZERO];
        }
        foreach (['RELEASED', 'REFUNDED', 'SETTLED_SPLIT'] as $to) {
            foreach (['HELD', 'DISPUTED', 'RESOLUTION_PENDING'] as $from) {
                $t[] = [$from, $to, 'reversal_confirmed', 'amended:F3', self::F3_TERMINAL];
            }
        }
        array_push($t,
            ['RELEASE_PENDING', 'REVERSED', 'failed_leg_funds_cover_shortfall', 'amended:F3', ['held_equals_zero', 'nothing_released_or_refunded']],
            ['REFUND_PENDING', 'REVERSED', 'failed_leg_funds_cover_shortfall', 'amended:F3', ['held_equals_zero', 'nothing_released_or_refunded']],
            ['RELEASE_PENDING', 'REFUNDED', 'failed_leg_funds_cover_shortfall', 'amended:F3', ['held_equals_zero', 'terminal_rule']],
            ['REFUND_PENDING', 'RELEASED', 'failed_leg_funds_cover_shortfall', 'amended:F3', ['held_equals_zero', 'terminal_rule']],
            ['RELEASE_PENDING', 'RELEASED', 'failed_leg_funds_cover_shortfall', 'amended:F3', ['held_equals_zero', 'terminal_rule']],
            ['RELEASE_PENDING', 'SETTLED_SPLIT', 'failed_leg_funds_cover_shortfall', 'amended:F3', ['held_equals_zero', 'terminal_rule']],
            ['REFUND_PENDING', 'REFUNDED', 'failed_leg_funds_cover_shortfall', 'amended:F3', ['held_equals_zero', 'terminal_rule']],
            ['REFUND_PENDING', 'SETTLED_SPLIT', 'failed_leg_funds_cover_shortfall', 'amended:F3', ['held_equals_zero', 'terminal_rule']],
        );

        return self::m('escrow', '1.0.0-rc.2', 'CREATED', ['RELEASED', 'REFUNDED', 'SETTLED_SPLIT', 'CANCELLED', 'EXPIRED', 'REVERSED'],
            ['CREATED', 'FUNDING_PENDING', 'CANCELLED', 'FUNDING_FAILED', 'EXPIRED', 'FUNDED', 'HELD', 'RELEASE_PENDING',
                'REFUND_PENDING', 'DISPUTED', 'RESOLUTION_PENDING', 'RELEASED', 'REFUNDED', 'SETTLED_SPLIT', 'REVERSED'], $t);
    }

    /** Refund and payout share one shape: request -> reserve/authorize -> submit -> outcome. */
    private static function moneyOut(string $name, string $held, string $trigger): StateMachine
    {
        return self::m($name, '0.6.0', 'requested', ['succeeded', 'failed', 'cancelled'],
            ['requested', $held, 'cancelled', 'submitted', 'succeeded', 'failed', 'unknown'], [
                ['requested', $held, $trigger, 'contract-author', self::MONEY_OUT],
                ['requested', 'cancelled', 'cancel', 'contract-author'],
                [$held, 'cancelled', 'cancel', 'contract-author'],
                [$held, 'submitted', 'submit', 'contract-author', self::PROVIDER_CALL],
                ['submitted', 'succeeded', 'confirmed', 'contract-author'],
                ['submitted', 'failed', 'failure_confirmed', 'contract-author'],
                ['submitted', 'unknown', 'timeout', 'contract-author'],
                ['unknown', 'succeeded', 'reconciled', 'contract-author'],
                ['unknown', 'failed', 'reconciled', 'contract-author'],
            ]);
    }

    /**
     * @param list<string> $terminal
     * @param list<string> $states
     * @param list<array{0: string, 1: string, 2: string, 3: string, 4?: list<string>}> $rows
     */
    private static function m(string $name, string $version, string $initial, array $terminal, array $states, array $rows): StateMachine
    {
        return new StateMachine($name, $version, $initial, $terminal, $states,
            array_map(static fn (array $r): Transition => new Transition($r[0], $r[1], $r[2], $r[3], $r[4] ?? []), $rows));
    }
}
