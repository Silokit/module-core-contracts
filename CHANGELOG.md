# Changelog

## Unreleased (0.1.0-dev)

- **D75 amendment §5: `PayerAccounts::counts()`**, a service principal's count of the Silo's payer accounts by provider
  and status, for an application's Admins (Rankini R29 step 3). No PERSONA, account or balance; Policy `COUNT` on
  `payer_account`. 165/165.

- **D75: linked payer accounts** (amendment v12.1.40, contracts 325ea72, `payment` 0.6.0; Rankini R29):
  - `IdType::PayerAccount` (`pyr_`);
  - the `PayerAccounts` port: startLink, completeLink (read from the provider), payerAccount, linked, balance (read
    live, never stored), unlink and options (the provider's own top-up and cash-out);
  - `SplitCollections::createIntent()` takes an optional `$payerAccountId`, collected by the provider's push;
  - lifecycle `payer-account`; the payment machines go to 0.6.0.

- **D73: `AgentDelegations::clients()`**, for the Admin's agent list (AG1, AG7): the agent clients, newest first, optionally
  of one status, each with the number of people holding a live delegation and when one was last used.

- **D73: `AgentDelegations::scopes()` and `maxDays()`**, for the application's consent page (the bundle's
  `Agents\AgentAuthorization`): the declared scopes with their sentences, and the longest a delegation may last.

- **D73: `AuthenticatedRequest` carries an optional `delegation`** (the `PolicyDelegation` verifyAgentAccess resolved), so Core's
  Silo resolution builds an agent's context with it; `security` then names it. 164/164.

- **Agents acting for a person, and MCP (D73, contracts 9e02415).**
  - Context:
    - `InitiatedVia::Agent` and `AuthenticationAssurance::Delegated`;
    - `SecurityContext` gains `agentClientId` and `delegationId` (both, and `delegated`, exactly when `agent`) and
      `withAgent()`; `toContract()` adds them only for agents, so earlier hashes are unchanged;
    - `SiloContext::forAgent(PolicyDelegation)`, for Core only, and `SiloContext::$delegation`, the live delegation verified with the token, so Policy needs no lookup.
  - Ids: `IdType::AgentClient` (`agc_`) and `Delegation` (`dlg_`).
  - Authentication: `AgentClientStatus` and `DelegationRevokeReason`; `DelegationScope`, which refuses a
    never-delegable cover; `DelegationRules` (the never-delegable list, the 30-day window, liveness,
    `policy.agent-client`'s precheck, refusal codes); and the `AgentDelegations` port, for module-auth.
  - Policy: `PolicyDelegation`.
  - MCP: `Mcp\Tool` (rule `mcp.tool-registration`) and `Mcp\ToolEffect`.
  - Errors: `ErrorCode::ScopeNotGranted` (403). An agent ranks below every factor in `AuthenticationRules`.
  - Machine versions: policy-document 1.0.0-rc.4; challenge, session, account-recovery and passkey 0.5.0. 164/164.

- **Field disclosure by viewer (D71, contracts 340dd1f).** `Policy\Viewer` (a relation and an optional PERSON),
  `PolicyRequest::$viewer`, `PolicyDecision::$fields`, `$withheld` and `discloses()`, the `Policy\Disclosure` port,
  and `ErrorCode::FieldWithheld` (403). The policy-document machine is at 1.0.0-rc.3.

- **Phones erased last (D68, contracts `6bd431b`).** `PersonEraser::HUB_FINAL`: erasers that run once every tombstone
  is applied, with a Hub subject. `ErasureSubject` gains an optional `addresses` argument (list of `Recipient`; Silo
  subjects only; sensitive). New interface `Identity\ErasureAddresses`, which module-auth implements, gives a
  PERSON's phones and recovery email to Core before a Silo tombstone is applied. 151/151.

- **Erasing a PERSON (D68, contracts identity 1.0.0-rc.4, module 1.0.0-rc.3).** `Identity\PersonEraser`,
  `ProvidesPersonErasers`, `ErasureSubject`, `ErasureReport`, `PersonFinancialPosition` (the money guards per
  PERSONA, for module-ecommerce), `ErasureRules` (order, guards, status, overdue) against the contracts vectors.
  `PersonDirectory` gains `erasure`, `placeLegalHold`, `releaseLegalHold`; `orderErasure` documents the guards.
  `ErrorCode::ErasureUnavailable` (503). Machine `module-installation` at 1.0.0-rc.3. contracts.lock at the merge
  of D67 and D68.

- **Images in over WhatsApp (D67, amendment v12.1.33).** Contracts pinned at `cf2f283` (`channels` 0.2.0).
  `Channels::fetchMedia` returning `Channels\InboundMedia` (stream, sniffed type, size, SHA-256; closing deletes the
  temporary copy; never serialized). `ChannelRules`: Meta's `image` and one Twilio image normalise to `image` content
  with the provider's reference in a separate sealed `media` part; `assertMediaFetchable`, `mediaUrlAllowed`,
  `assertMediaRedirects`, `sniffImage`, `mediaCheck`, `checkMaxImageBytes`; `IMAGE_TYPES`, `MEDIA_HOSTS`,
  `*_MAX_IMAGE_BYTES`. `ErrorCode::MediaUnavailable` (409) and `MediaRefused` (422). Lifecycle `inbound-message` 0.2.0.

- **Phone match (D66).** `PhoneAuthentication::matchPhone`: which of the caller's candidates holds a phone, or null.
  `AuthenticationRules::checkPhoneMatch`, `phoneMatchLimit`, `phoneMatch`; `PHONE_MATCH_*`; `LIMIT_WINDOWS` gains the
  three hourly `phone_match_*` windows; the authentication machines at 0.4.0. Contracts pinned at `7ecf939`.

- **Passkeys (D65, amendment v12.1.28).** Contracts pinned at `1534811` (`authentication` 0.3.0). Port
  `Authentication\Passkeys` (enrollment grants, registration and assertion ceremonies, listing, revoking by holder or
  operator). `AuthenticationRules`: `passkeyCounter`, `passkeyAddition`, `sessionAssurance`, `assuranceAdmits`,
  `checkPasskeyConfig`, the passkey token patterns and timings, and reserved actions `auth.passkey.register` and
  `auth.passkey.revoke` (`step_up`, naming the session; a revocation also its passkey). `ErrorCode::AssuranceRequired`
  (401). Lifecycle `passkey`; `challenge`, `session` and `account-recovery` at 0.3.0. `startSession` documents its
  `passkey_grant`. The WebAuthn ceremony (CBOR, COSE, signatures) is module-auth's, so this package stays
  dependency-free.
- **Assistant-initiated actions (D64, amendment v12.1.31).** Contracts pinned at `c5009e7`. `Context\InitiatedVia`
  (`direct`, `assistant`); `SecurityContext::$initiatedVia` (default `direct`, left out of `toContract()` unless
  `assistant`, so earlier audit hashes stay the same) and `withInitiatedVia()`; `SiloContext::viaAssistant()` for
  the application's integration.
- **Settings in the caller's unit of work (D63, amendment v12.1.30).** `Configuration\Settings` gains `setIn` and
  `clearIn`, taking the caller's `WorkTransaction`: set() and clear() inside an application's own unit of work, as
  D56's `openReceivable`. No contract document changes.
- **Send to a PERSON (D62, amendment v12.1.29).** Contracts pinned at `add8ae8` (`communications` 0.4.0). Port
  `Authentication\PersonPhones` (`phoneOf`, `holdsPersona`), which module-auth implements for module-communications.
  `CommunicationRules::assertPersonReachable`, conformance-tested against `communications.json` `persons`.
  `ErrorCode` gains `RECIPIENT_UNAVAILABLE` (409). Machine `message` 0.4.0 (`recipient_unavailable`).
- `ChannelRules` flood cap and sender order, and `WhatsAppRules::windowOpen`, read timestamps with fractions and compare
  them to the microsecond (contracts `d97b316`); they refused a real clock's `…:12.345678Z`. Found by Rankini's handler.
- **Platform-only collections (D59, amendment v12.1.25).** Contracts pinned at `c6bd0aa` (`payment` 0.5.0).
  `Payment\SplitRule::plan` takes 0–10 shares: with none, the whole amount is the platform share and the
  provider's `split_collection` declaration is not checked. Conformance-tested against the new `split.json`
  vectors. Payment machines at 0.5.0.

- **Supplier payouts by a service principal (D58, amendment v12.1.24).** Contracts pinned at `9bbcbc8`
  (`payment` 0.4.0). Port `Payment\SupplierPayouts` (`request`, `requestMany`, `send`, `refresh`, `payout`,
  `forBasis`), which module-ecommerce implements; only the operator service principal drives it (Policy
  `PAY_SUPPLIER` on `payout`). `Payment\PayoutRule`: `basisAllowed`, `net`, `platformFunds`, conformance-tested
  against `payout.json`. `ErrorCode` gains `PAYOUT_BASIS_PAID` (409). Payment machines at 0.4.0.

- **Collections split at the provider (D56, amendment v12.1.23).** Contracts pinned at `04dcc0f` (`payment`
  0.3.0, `ledger` 1.0.0-rc.3). Port `Payment\SplitCollections` (payee accounts, split intents for a `ServiceRef`,
  collection, verification, release, refund with allocation, receivables, payouts blocked when overdue), which
  module-ecommerce implements. `Payment\SplitRule`: `plan`, `shareInitial`, `netReceivables`, `refund`, `overdue`,
  conformance-tested against `split.json`. Machine `split-share`; payment machines at 0.3.0. `IdType` gains
  `PayeeAccount` (`pya_`), `SplitShare` (`shr_`), `Receivable` (`rcb_`); `ErrorCode` gains `SPLIT_NOT_SUPPORTED`,
  `PAYEE_ACCOUNT_REQUIRED`, `RECEIVABLE_OVERDUE`.

- **Idempotency inside a unit of work (D55, amendment v12.1.22).** Contracts pinned at `5c3f2db`.
  `SiloWork::runIdempotent($context, $operation, $key, $request, $work)`: the idempotency record is claimed,
  the work run and its result stored in one transaction. `IdempotencyRule::atomicAttempt()` (reference
  `atomic_attempt`), conformance-tested against `idempotency.json` `atomic_cases`. *Migration:* implementers of
  `SiloWork` add the method (Core does).

- **Recovery email read, replace, remove (D54).** Contracts pinned at `1a1a15e` (`authentication` 0.2.0).
  `PhoneAuthentication::recoveryEmail()` and `removeRecoveryEmail()`; `setRecoveryEmail()` takes an optional
  step-up grant. `AuthenticationRules::recoveryEmailChange()` (rule authentication.recovery-email-change);
  `AUTH_ACTIONS` maps an action to the purposes it may use (`auth.recovery_email.remove` for `step_up`).
  Lifecycles `challenge`, `session`, `account-recovery` follow their domain to 0.2.0. *Migration:*
  implementers of `PhoneAuthentication` add the two methods.

- **`PersonDirectory::get($caller, $personId)`** binds the contracts operation `getPerson`
  (`GET /persons/{person_id}`; Policy READ on person). *Migration:* implementers add it (Core does).

- **Application tables** (D53, amendment v12.1.20). Contracts pinned at `63f3711` (`module` 1.0.0-rc.2).
  New `Application\ApplicationRules` (rules application.*): application ids, the prefix rules on a
  migration's text, the tables check after it, and application events, conformance-tested against
  `conformance/vectors/application.json`. Lifecycle `module-installation` follows its domain to 1.0.0-rc.2.

- **Modules reach the PERSON directory and other modules (D52).** `HubServices::persons()` (the Hub
  PERSON directory, Policy-checked) and `HubServices::extension($name)` (another booted module's extension,
  or null). module-auth uses them to create the PERSON on a first sign-in and to queue codes through
  module-communications.

- **Phone sign-in** (D52, amendment v12.1.19). Contracts pinned at `29483fd` (authentication 0.1.0). New
  `Authentication\PhoneAuthentication` (module-auth implements it: challenges, grants, sessions, devices,
  recovery, access-token verification) and `AuthenticationRules` (rules authentication.*: Hub keys,
  fingerprints, code and token hashes, unbiased codes, binding digests, targets, attempts, blocks and locks,
  sliding-window limits, code policy, grants, HS256 access tokens, refresh rotation, new devices, answers,
  recovery decisions, the `silokit.phone` auth_ref), conformance-tested against
  `conformance/vectors/authentication.json`. Lifecycles `challenge`, `session`, `account-recovery`.
  `Database\HubWork` and `Module\HubServices` (extends `Services`, so existing implementations stay valid):
  one Hub transaction with Hub audit and Hub outbox, for modules whose records live in the Hub (D52 A4).

- **Settings per place** (D51, amendment v12.1.18). Contracts pinned at `951297a` (configuration 0.2.0).
  `Settings::value`, `setting`, `settings` and `versions` take an optional `$scope` (`<scope_type>:<id>`);
  new `Settings::overrides`. *Breaking for implementers* (module-configuration and test doubles add the
  parameter). `SettingRules` gains `scopeRef`, `appliesTo`, `changeLayer`, `nextVersion`, and a scope for
  `resolve` and `changeDigest` (a Silo-layer digest is unchanged); conformance-tested.

- **Localization interfaces** (translations, D47, D50). Contracts pinned at `860f52d`.
  `Localization\Locales`, `Translator` and `Formatter` (module-localization implements them),
  `LocaleRules` (rules localization.tag, supported, resolve, direction, key, catalogue, message with the
  allowed ICU subset, completeness, fallback, isolate) and `LocaleFormat` (rule localization.format from
  a locale's CLDR data: integers, money from minor units with the registry's scale, short date and time in
  an explicit time zone; no floating point, no intl needed), conformance-tested against
  `conformance/vectors/localization.json` (CLDR 41) plus noon and midnight, which the vectors lack.
  `PersonDirectory::setPreferredLocale` (identity 1.0.0-rc.3). Lifecycle `message` follows 0.2.0.
  `ZonedTime` (a timestamp with the IANA zone to show it in) is what a message's date and time arguments take.

- **Communications interfaces** (adoption track T3.2, D46). Contracts pinned at `7b6e0a1`.
  `Communications\Messages` (the service module-communications implements), `MessageTransport` (the
  provider port per channel), `OutboundMessage`, `TransportFailure`, `Recipient` (normalising, masking and
  the keyed fingerprint; never serialized, dumps masked) and `CommunicationRules` (retry, cap, the per-Silo
  sealing key and associated data), conformance-tested against `conformance/vectors/communications.json`.
  Lifecycle `message`. `IdType::Message` (`msg_`).
- **Storage interfaces** (adoption track T3.1, D44). Contracts pinned at `8f435bf`.
  `Storage\FileStorage` (the service module-storage implements), `Storage\ObjectStore` (the adapter
  port for local, S3-compatible and Google Cloud Storage), `StorageKey`, `SubjectRef`, and
  `StorageRules` (rules storage.path, storage.write with type sniffing, storage.delete,
  storage.retention), conformance-tested against `conformance/vectors/storage.json`. Lifecycle
  `storage-object`. `ErrorCode::StorageUnavailable` (503, retryable), `IdType::StorageObject` (`obj_`).
- **Adoption track T1 and T2 interfaces** (D38, contracts approved in D42, D41). Contracts pinned at
  `bb640bc`.
  - `Identity\AuthRef` and `Identity\PersonDirectory`: PERSON lookup by exact auth_ref, creation,
    linking a second sign-in, PERSONAs, erasure (rules identity.auth-ref-unique, identity.lookup,
    identity.erasure).
  - `Policy\PolicyInstallations` and the `policy-document` lifecycle (rule policy.install).
  - `Escrow\ServiceEscrows` and `Escrow\ServiceRef` (rules service.*).
  - `Money\ProductPrice` (rules service.amount, product.payer-chosen), `Money\ProviderFee` (rule
    provider-fee.allocation, checked against the contract's `provider_fees` vectors, exact for
    18-digit amounts), `Money\ProviderFeeBearer`, `Money\ProviderFeePolicies`; ID type
    `ProviderFeePolicy` (`pfp_`).
  - `Event\BrokerPublisher` (rule event.broker-delivery); `IdempotencyStore::complete()` documents rule
    idempotency.atomic-completion.
  - Lifecycle versions follow the contracts: order 1.0.0-rc.3; escrow, escrow-leg, dispute and
    provider-reversal 1.0.0-rc.2; payment-intent, refund, payout and webhook-event 0.2.0. No
    transition changed.
  - Interfaces only: nothing implements them yet (Core and `module-ecommerce` next).
- Tests: the pinned-commit check also works on Windows.
- Admin pages: `Module\AdminPage` (id, title, route, section, the Policy action and resource needed to
  see it, order, Tabler icon), `Module\ProvidesAdminPages` (a module's extension declares its pages)
  and `Module\AdminMenu` (Core's and the installed modules' pages, checked: a module declares only its
  own, `core.` is Core's, ids and routes unique; in display order). The Admin in `module-frontend`
  renders what is installed (v12 §17, D30).
- `Module\Services::approvedChanges()` and `connectionFor()`.
- `Module\Provider`, `Module\Services` and `Security\SecurityExtension` (D36): how a module boots from
  what Core hands it, so an application gets modules through the facade after `composer install`.
- `Change\ApprovedChanges` (the `approved_change` guard for sensitive changes) and
  `Deployment\Deployments` (read-only deployment lookup): what `module-domain` needs from Core's
  change approvals and from `module-deploy`, without reading their tables.
- Escrow lifecycle: the four F3 failed-leg terminal transitions completed in contracts `0400f7e`.
- `Money\FeeRule` (F2, approved 3 Dec 2026): contracts `fee/rule` and rule `fee.cumulative`, checked
  against the contract fee vectors; overflow-safe for 18-digit amounts.
- F3 approved: escrow and provider-reversal F3 transitions are `amended:F3` and live. Escrow,
  escrow-leg, dispute and provider-reversal lifecycles at `1.0.0-rc.1`. Contracts pinned at `b0855ab`.
- ID type `GigApplication` (`gap_`): gig applications (contracts rule `gig.consent`). Contracts pinned at `bfcb131`.
- `Escrow\ConditionalEscrows`: how modules outside the financial engine (first, `module-gigs`) pay for
  work through escrow. Callers never supply evidence; the engine builds it and binds releases to
  `escrow.gig_id`. Escrow, escrow-leg, dispute and provider-reversal lifecycles move to 0.3.0 (no
  transition changes). Contracts pinned at `bd5799c`.
- **D29 touchpoints (draft contracts, Gates 3 and 4).** `Readiness\` (`CheckDefinition`, `CheckResult`,
  `CheckOutcome`, `ReadinessTarget`, `ReadinessReport`, interfaces `ReadinessCheck`, `ReadinessRunner`,
  `ReadinessReports`), `Domain\DomainConnections`, `Deployment\Environment`, ID types
  `ReadinessReport` (`rdy_`) and `DomainConnection` (`dcn_`). A report's verdict is derived from its
  results (unknown blocks like failed) and loading verifies verdict and digest. Contracts pinned at
  `254ebc0`.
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
