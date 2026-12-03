<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Module;

use SiloKit\Contracts\Audit\AuditWriter;
use SiloKit\Contracts\Change\ApprovedChanges;
use SiloKit\Contracts\Database\SiloWork;
use SiloKit\Contracts\Identifier\SiloId;
use SiloKit\Contracts\Policy\Authorization;
use SiloKit\Contracts\Recovery\RecoveryPause;
use SiloKit\Contracts\Security\FreezeCheck;
use SiloKit\Contracts\Security\SecuritySignals;
use SiloKit\Contracts\Time\Clock;

/**
 * What Core hands a module's Provider at boot (v12.1.1 §14 "service provider"; D36). A module builds
 * its services from these and nothing else: it never opens connections or reads configuration files
 * itself.
 */
interface Services
{
    public function clock(): Clock;

    /** Units of work: one Silo transaction with its Audit and Outbox. */
    public function work(): SiloWork;

    /** Authorization for use inside work() (Policy read and allowed decisions audited in the same transaction). */
    public function authorization(): Authorization;

    /** Authorization and Audit on their own connections, for components that act while an application transaction is open (Sniffer Dog). */
    public function ownSessionAuthorization(): Authorization;

    public function ownSessionAudit(): AuditWriter;

    /** The Hub database, for modules whose records live in the Hub (freezes, domains). */
    public function hub(): \PDO;

    /** The `no_active_freeze` guard: the security module's, or one that answers "frozen" for everything when it is missing. */
    public function freezes(): FreezeCheck;

    /** Sniffer Dog's signals, or allow-all when the security module is missing (it is mandatory in production). */
    public function signals(): SecuritySignals;

    public function recoveryPause(): RecoveryPause;

    /** The `approved_change` guard for sensitive changes (Core's approval workflow). */
    public function approvedChanges(): ApprovedChanges;

    /** development, staging or production (silokit.yaml). */
    public function environment(): string;

    /** puppy or guard_dog (silokit.yaml). */
    public function securityMode(): string;

    /** The connection name serving a Silo (its Hub placement), for contexts a module creates itself. Throws for an unknown Silo. */
    public function connectionFor(SiloId $siloId): string;

    /** The platform-owned Silo. */
    public function platformSiloId(): SiloId;

    /** @return array<string, mixed> this module's section of the runtime configuration (secrets come from the environment or a vault, never silokit.yaml) */
    public function config(): array;
}
