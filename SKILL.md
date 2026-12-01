---
name: silokit-module-core-contracts
description: Use when PHP code needs SiloKit money, identifiers, timestamps, lifecycles, error codes, idempotency hashing, ledger balance checks or the Core service interfaces.
---

1. Money is `Money::of(int $minor, 'ZAR')` or `Money::fromContract([...])`. Never floats, never
   `round()`. Split amounts with `Allocation::largestRemainder()`.
2. Validate external IDs with `Id::of(IdType::X, $value)` and `SiloId::of()`. A caller's SiloId is a
   request, not a grant: only a `SiloResolver` produces a `SiloContext`.
3. Before changing a status, call `Machines::get('<name>')->require($from, $to, $trigger)` and enforce
   every returned guard. Never pass `includeProposed: true` in production code.
4. Hash mutations with `RequestFingerprint::of()` and decide with `IdempotencyRule::decide()`.
5. Throw `SiloKitException` with a contract `ErrorCode`. Never invent codes.
6. Don't add database, HTTP or provider code to this package.
