# Instructions for agents

- This package mirrors `Silokit/contracts` at the version and commit in `../contracts.lock.json`.
  Change it only to follow a contracts change: bump the lock, update the handwritten code, and run
  `composer conformance` with `SILOKIT_CONTRACTS_DIR` pointing at that checkout.
- Code is handwritten (spec §4.1). Don't generate it from the contracts.
- Never mark a proposed transition live. Never add floats for money, wildcard Silo scope, secrets or
  storage.
- Every regex anchored with `$` needs the `D` modifier, so a trailing newline can't slip through.
