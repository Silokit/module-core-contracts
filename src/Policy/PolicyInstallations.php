<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Policy;

use SiloKit\Contracts\Context\SiloContext;
use SiloKit\Contracts\Identifier\Id;
use SiloKit\Contracts\Idempotency\IdempotencyKey;

/**
 * Installing a Silo's Policy document through a sensitive change (adoption track D38 T1.2; rule
 * policy.install; lifecycle `policy-document`; operations installPolicy, getActivePolicy,
 * getPolicyInstallation). Core implements it.
 *
 * propose() records the document as `proposed` with a `security_policy` sensitive change bound to its
 * `document_digest` (RFC 8785). The document becomes `active` only when that change is authorized for
 * the same digest by an approver who is not the proposer (Change\ApprovedChanges, rule change.digest),
 * with a version above the active one; the previous active document is `superseded` in the same
 * transaction. At most one active document per Silo, and a Silo with none denies everything. A Silo's
 * first document is installed by a platform operator acting in the platform-owned Silo.
 *
 * Arrays are contracts documents: policy/installation, policy/document.
 */
interface PolicyInstallations
{
    /**
     * @param string $version semver, above the active document's
     * @param list<array<string, mixed>> $rules contracts policy/rule
     */
    public function propose(SiloContext $context, string $version, array $rules, string $reason, IdempotencyKey $key): array;

    /**
     * Activates a proposed document once its change is approved for its digest. Fails closed: when the
     * approval can't be confirmed nothing changes. Returns the installation.
     *
     * @throws \SiloKit\Contracts\Error\SiloKitException INVALID_TRANSITION, POLICY_DENIED
     */
    public function activate(SiloContext $context, Id $policyId): array;

    /** Rejects a proposed document. Returns the installation. */
    public function reject(SiloContext $context, Id $policyId, string $reason): array;

    /** The context Silo's active installation, or null when it has none (and so denies everything). */
    public function active(SiloContext $context): ?array;

    /** @throws \SiloKit\Contracts\Error\SiloKitException RESOURCE_NOT_FOUND */
    public function installation(SiloContext $context, Id $policyId): array;
}
