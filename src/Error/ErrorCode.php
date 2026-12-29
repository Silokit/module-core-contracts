<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Error;

/**
 * Error codes from contracts `schemas/common/error-codes.json`.
 * Order, HTTP status and retryability must match the contract exactly (conformance-tested).
 */
enum ErrorCode: string
{
    case ValidationFailed = 'VALIDATION_FAILED';
    case Unauthenticated = 'UNAUTHENTICATED';
    case PolicyDenied = 'POLICY_DENIED';
    case FieldWithheld = 'FIELD_WITHHELD';
    case PersonaInvalid = 'PERSONA_INVALID';
    case SiloAccessDenied = 'SILO_ACCESS_DENIED';
    case SiloSuspended = 'SILO_SUSPENDED';
    case ResourceNotFound = 'RESOURCE_NOT_FOUND';
    case IdempotencyKeyRequired = 'IDEMPOTENCY_KEY_REQUIRED';
    case IdempotencyConflict = 'IDEMPOTENCY_CONFLICT';
    case IdempotencyInProgress = 'IDEMPOTENCY_IN_PROGRESS';
    case InvalidTransition = 'INVALID_TRANSITION';
    case ConcurrencyConflict = 'CONCURRENCY_CONFLICT';
    case InsufficientFunds = 'INSUFFICIENT_FUNDS';
    case CurrencyMismatch = 'CURRENCY_MISMATCH';
    case LedgerUnbalanced = 'LEDGER_UNBALANCED';
    case EvidenceInsufficient = 'EVIDENCE_INSUFFICIENT';
    case ProviderOutcomeUnknown = 'PROVIDER_OUTCOME_UNKNOWN';
    case Frozen = 'FROZEN';
    case RealMoneyBlocked = 'REAL_MONEY_BLOCKED';
    case RecoveryMode = 'RECOVERY_MODE';
    case FinancialEnforcementUnavailable = 'FINANCIAL_ENFORCEMENT_UNAVAILABLE';
    case AuditUnavailable = 'AUDIT_UNAVAILABLE';
    case MembershipUnverifiable = 'MEMBERSHIP_UNVERIFIABLE';
    case SiloContextUnverified = 'SILO_CONTEXT_UNVERIFIED';
    case ModuleIncompatible = 'MODULE_INCOMPATIBLE';
    case ModuleUntrusted = 'MODULE_UNTRUSTED';
    case WebhookRejected = 'WEBHOOK_REJECTED';
    case MediaUnavailable = 'MEDIA_UNAVAILABLE';
    case MediaRefused = 'MEDIA_REFUSED';
    case StorageUnavailable = 'STORAGE_UNAVAILABLE';
    case RateLimited = 'RATE_LIMITED';
    case SplitNotSupported = 'SPLIT_NOT_SUPPORTED';
    case PayeeAccountRequired = 'PAYEE_ACCOUNT_REQUIRED';
    case ReceivableOverdue = 'RECEIVABLE_OVERDUE';
    case PayoutBasisPaid = 'PAYOUT_BASIS_PAID';
    case WhatsAppWindowClosed = 'WHATSAPP_WINDOW_CLOSED';
    case RecipientUnavailable = 'RECIPIENT_UNAVAILABLE';
    case AssuranceRequired = 'ASSURANCE_REQUIRED';
    case ErasureUnavailable = 'ERASURE_UNAVAILABLE';
    case ScopeNotGranted = 'SCOPE_NOT_GRANTED';
    case InternalError = 'INTERNAL_ERROR';

    public function httpStatus(): int
    {
        return match ($this) {
            self::ValidationFailed, self::IdempotencyKeyRequired, self::WebhookRejected => 400,
            self::Unauthenticated, self::AssuranceRequired => 401,
            self::PolicyDenied, self::FieldWithheld, self::ScopeNotGranted, self::PersonaInvalid, self::SiloAccessDenied, self::SiloSuspended,
            self::RealMoneyBlocked, self::ModuleUntrusted => 403,
            self::ResourceNotFound => 404,
            self::IdempotencyConflict, self::IdempotencyInProgress, self::InvalidTransition,
            self::ConcurrencyConflict, self::ProviderOutcomeUnknown, self::ReceivableOverdue, self::PayoutBasisPaid, self::WhatsAppWindowClosed,
            self::RecipientUnavailable, self::MediaUnavailable => 409,
            self::InsufficientFunds, self::CurrencyMismatch, self::LedgerUnbalanced,
            self::EvidenceInsufficient, self::ModuleIncompatible, self::SplitNotSupported, self::PayeeAccountRequired, self::MediaRefused => 422,
            self::Frozen => 423,
            self::RateLimited => 429,
            self::SiloContextUnverified, self::InternalError => 500,
            self::RecoveryMode, self::FinancialEnforcementUnavailable, self::AuditUnavailable,
            self::MembershipUnverifiable, self::StorageUnavailable, self::ErasureUnavailable => 503,
        };
    }

    public function retryable(): bool
    {
        return match ($this) {
            self::IdempotencyInProgress, self::ConcurrencyConflict, self::RecoveryMode,
            self::FinancialEnforcementUnavailable, self::AuditUnavailable,
            self::MembershipUnverifiable, self::StorageUnavailable, self::RateLimited => true,
            default => false,
        };
    }
}
