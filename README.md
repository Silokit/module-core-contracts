# silokit/module-core-contracts

Framework-neutral PHP contracts for SiloKit: value objects, enums, lifecycles, exceptions and service
interfaces. Every other PHP package depends on this one, and only this one, at build time
(spec v12.1.1 §4.1, §5.3). Build step 2a. Its own repository under amendment v12.1.3 (D27).

**Status:** 0.1.0-dev, conforming to [Silokit/contracts](https://github.com/Silokit/contracts) **0.2.0**
(pinned in `contracts.lock.json`). Not released.

## Contains

| Namespace | What |
| --- | --- |
| `Error` | `ErrorCode` (all 29 contract codes, with HTTP status and retryability), `SiloKitException`, `ContractViolation`, `ProblemDetails` (RFC 9457 body that never leaks internal messages) |
| `Money` | `Currency` (registry and scales), `Money` (integer minor units, never floats), `Allocation` (largest remainder), `FeeRule` (cumulative platform fee), `ProviderFee` (pro-rata provider fee per release leg, D41), `ProviderFeeBearer`, `ProviderFeePolicies`, `ProductPrice` (fixed or payer-chosen; the expected amount comes from the product) |
| `Identifier` | `IdType` + `Id` (prefixed ULIDs, generation), `SiloId` |
| `Time` | `Timestamp` (RFC 3339 UTC `Z`), `Clock` |
| `Json` | `CanonicalJson` (RFC 8785 subset, SHA-256 digests) |
| `Idempotency` | `IdempotencyKey`, `RequestFingerprint`, `IdempotencyRule`, `IdempotencyStatus`, `Scope` (hub or one Silo), `IdempotencyStore` |
| `Ledger` | `JournalLine`, `Direction`, `JournalRules` (per-currency balance) |
| `Audit` | `AuditChain` (hash chain and checkpoint verification), `AuditWriter`, `AuditResult` |
| `Lifecycle` | `StateMachine`, `Transition`, `Machines` (14 Foundation v1 lifecycles and `policy-document`) |
| `Context` | `SiloContext` (immutable, verified), `Principal` (PERSONA or service principal), `SecurityContext`, `SiloResolver`, `AuthenticatedRequest` (optionally carries the credential id, never the credential, for replay detection) |
| `Policy` | `PolicyDecisionPoint` (deny by default), `Authorization` (Policy + Audit, what modules call), `PolicyRequest`, `PolicyDecision`, `Effect`, `PolicyInstallations` (a Silo's Policy document through a sensitive change) |
| `Database` | `SiloWork` + `WorkTransaction`: a module's rows, Audit and Outbox in one Silo transaction (spec 6.3); the only way modules reach a database |
| `Recovery` | `FinancialRecovery`: the financial module's checks Core's restore waits for before money resumes; `RecoveryPause`: the `not_in_recovery_pause` guard (spec 12.2.2) |
| `Security` | `FreezeScope`, `FreezeCheck` (the `no_active_freeze` guard), `FreezeGuard::assertNotFrozen()`, `SecuritySignals` + `SignalDecision` (report events to Sniffer Dog), `SecurityEvent` (the typed event vocabulary: use it instead of free strings, so a rule can't silently miss) |
| `Event` | `EventEnvelope`, `Outbox` (transactional), `Consumer`, `EventTransaction` (receipt + effect atomically), `BrokerPublisher` (outbox to a message bus) |
| `Identity` | `AuthRef` (how an application or identity provider knows a PERSON; guests), `PersonDirectory` (the Hub's PERSON and PERSONA registry for framework integrations: lookup, create, link, PERSONAs, erasure) |
| `Escrow` | `ConditionalEscrows` (gigs), `ServiceEscrows` + `ServiceRef` (escrow for an application's own service, released or refunded together by its operator, D41) |
| `Module` | `ModuleRegistry`, `Extension`, `ModuleNotInstalled` (D6), `ModuleSecurityScan` + `ModuleScanResult` (install-time scan) |

## Deliberately not here

No database access, policy engine, audit storage, Silo resolver or payment-provider code. Those live
in `module-core`, `module-security` and `module-ecommerce`.

## Rules

- **The contracts win.** If this code and the pinned contracts differ, this code is wrong. The
  conformance suite compares every error code, currency, identifier prefix, lifecycle transition,
  guard and source label, and runs the canonical-hash, idempotency, ledger, allocation and
  audit-chain vectors.
- **Proposed transitions are off.** `proposed:F#` transitions (for example escrow `REVERSED`, F3) are
  excluded unless a caller passes `includeProposed: true`. Production code must not.
- **Guards are the caller's job.** `StateMachine::require()` returns the transition and its guard
  names; the implementing module enforces every guard before persisting the new state.

## Develop

```bash
composer install
git clone https://github.com/Silokit/contracts .contracts
git -C .contracts checkout "$(php -r 'echo json_decode(file_get_contents("contracts.lock.json"))->commit;')"
composer test
```

Or point `SILOKIT_CONTRACTS_DIR` at an existing contracts checkout. Conformance tests **fail** (they
don't skip) when the contracts are missing or not the pinned version and commit. CI uses the shared
workflow `Silokit/.github/.github/workflows/php-package.yml`, which also warns when the pin is behind
the latest contracts release.

Requires PHP 8.2+ with `bcmath`, `json` and `mbstring`.
