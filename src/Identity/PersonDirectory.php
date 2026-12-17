<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Identity;

use SiloKit\Contracts\Context\AuthenticatedRequest;
use SiloKit\Contracts\Identifier\Id;
use SiloKit\Contracts\Idempotency\IdempotencyKey;

/**
 * The Hub's PERSON and PERSONA registry as applications and framework integrations reach it (adoption
 * track D38 T1.2; contracts `docs/framework-integration.md` §1; operations findPersonByAuthRef, getPerson,
 * createPerson, linkAuthRef, createPersona, listPersonas, orderPersonErasure; D68 erasure reads and legal holds).
 * Core implements it.
 *
 * The caller is the application's integration **service principal**, never the user being signed in,
 * and every call is authorized by Policy and audited (rule identity.lookup). There is no listing or
 * partial search of PERSONs. Mutations take the client's idempotency key; integrations derive it from
 * the auth_ref so concurrent first sign-ins create one PERSON (§7 conformance 1).
 *
 * Arrays are contracts documents: identity/person, persona/persona, identity/erasure.
 * Refusals throw SiloKitException with the contract code; nothing is partly applied.
 */
interface PersonDirectory
{
    /**
     * Exact (`provider`, `subject`) match only (rule identity.lookup).
     *
     * @throws \SiloKit\Contracts\Error\SiloKitException RESOURCE_NOT_FOUND when no PERSON has it, POLICY_DENIED
     */
    public function findByAuthRef(AuthenticatedRequest $caller, AuthRef $ref): array;

    /**
     * The PERSON by id (operation getPerson): Policy READ on person.
     *
     * @throws \SiloKit\Contracts\Error\SiloKitException RESOURCE_NOT_FOUND, POLICY_DENIED
     */
    public function get(AuthenticatedRequest $caller, Id $personId): array;

    /** @throws \SiloKit\Contracts\Error\SiloKitException VALIDATION_FAILED when $ref belongs to another PERSON (rule identity.auth-ref-unique) */
    public function create(AuthenticatedRequest $caller, string $displayName, AuthRef $ref, IdempotencyKey $key): array;

    /**
     * Adds a second sign-in method. Linking a reference the PERSON already has changes nothing; one that
     * belongs to another PERSON is refused (rule identity.auth-ref-unique). Returns the PERSON.
     */
    public function linkAuthRef(AuthenticatedRequest $caller, Id $personId, AuthRef $ref, string $reason, IdempotencyKey $key): array;

    /**
     * Sets or clears (null) the PERSON's preferred locale, on the person's behalf (operation
     * setPreferredLocale; rule localization.preference): Policy UPDATE on person, Hub Audit. The locale must
     * be canonical; it is kept even where a Silo does not support it. Returns the PERSON.
     */
    public function setPreferredLocale(AuthenticatedRequest $caller, Id $personId, ?string $locale, IdempotencyKey $key): array;

    /**
     * Grants the PERSON a PERSONA in the request's Silo, as the application's onboarding decides.
     *
     * @param array<string, string|bool|int> $attributes
     */
    public function createPersona(AuthenticatedRequest $caller, Id $personId, string $role, array $attributes, IdempotencyKey $key): array;

    /**
     * The PERSON's PERSONAs that the caller may see (the request's Silo unless Policy allows more).
     *
     * @return list<array<string, mixed>>
     */
    public function personas(AuthenticatedRequest $caller, Id $personId): array;

    /**
     * Orders the PERSON's erasure (operation orderPersonErasure; rule identity.erasure, D68): Policy ERASE on person,
     * sensitive. Refused with ERASURE_UNAVAILABLE when an installed module declares personal data and registers no
     * eraser, FINANCIAL_ENFORCEMENT_UNAVAILABLE when money is installed and no financial position answers, and
     * INVALID_TRANSITION naming the guard (person_not_erased, no_unsettled_funds, no_open_disputes, no_legal_holds,
     * retention_plan) while any PERSONA of the PERSON, in any Silo, has unsettled funds or an open dispute, or a legal
     * hold stands. In one Hub transaction it writes the tombstones, revokes the PERSONAs and sets the PERSON `erased`;
     * the erasers run when Core applies the tombstones. Ledger, escrow and audit records are never deleted.
     *
     * @return array<string, mixed> contracts identity/erasure, `ordered` until every tombstone is applied
     */
    public function orderErasure(AuthenticatedRequest $caller, Id $personId, string $retentionPlanRef, string $reason, IdempotencyKey $key): array;

    /**
     * The PERSON's erasure (Policy READ on person).
     *
     * @return array<string, mixed> contracts identity/erasure
     * @throws \SiloKit\Contracts\Error\SiloKitException RESOURCE_NOT_FOUND when none was ordered
     */
    public function erasure(AuthenticatedRequest $caller, Id $personId): array;

    /**
     * Places a legal hold on the PERSON (D68 E4): Policy HOLD on person, sensitive, Hub Audit. Placing the same
     * hold again changes nothing.
     *
     * @return array<string, mixed> contracts identity/person-legal-hold
     */
    public function placeLegalHold(AuthenticatedRequest $caller, Id $personId, string $holdRef, string $reason): array;

    /**
     * Releases it: Policy RELEASE_HOLD on person, sensitive, Hub Audit. Releasing a released hold changes nothing.
     *
     * @return array<string, mixed> contracts identity/person-legal-hold
     * @throws \SiloKit\Contracts\Error\SiloKitException RESOURCE_NOT_FOUND for an unknown hold
     */
    public function releaseLegalHold(AuthenticatedRequest $caller, Id $personId, string $holdRef, string $reason): array;
}
