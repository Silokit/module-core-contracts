# Changelog

## Unreleased (0.1.0-dev)

- `Recovery\RecoveryPause`: the `not_in_recovery_pause` guard money operations check.
- `Recovery\FinancialRecovery` (moved from module-core) so the financial module can implement it.
- `Database\SiloWork` and `WorkTransaction` (D28): atomic module work with transactional Audit and
  Outbox.
- `Security\SecurityEvent`: typed signal vocabulary (`CATALOG` of types and the attributes each always
  carries) for login, OTP, sign-up, token use, orders, payouts, refunds, webhooks and denials.
  `AuthenticatedRequest` gains an optional `credentialId` (a token's jti).
- First handwritten contracts package, conforming to Silokit/contracts 0.2.0
  (`143525ad18eca54254e722a156a6af0243a08420`).
- Error codes, currencies, identifiers, timestamps, canonical JSON, idempotency rule, ledger balance,
  audit chain, 14 Foundation v1 lifecycles, Silo context, Policy, Audit, outbox and module interfaces.
- 54 tests: 28 conformance (all against the pinned contracts) and 26 unit.
