<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Identity;

use SiloKit\Contracts\Error\ContractViolation;

/**
 * An authentication reference: how an application or identity provider knows a PERSON (contracts
 * `identity/person.auth_refs`; rule identity.auth-ref-unique). A reference belongs to at most one PERSON
 * in the Hub. `docs/framework-integration.md` §1: `provider` is `app:<application-id>` for an
 * application's own accounts, `app-guest:<application-id>` for a guest payer (rule service.payer), or an
 * identity provider's name; `subject` is the stable, opaque user identifier, never an email address or
 * phone number. Compared exactly: no case folding or trimming.
 */
final class AuthRef
{
    private const PROVIDER = '/^(?:app|app-guest):[a-z0-9][a-z0-9._-]{0,99}$|^[a-z][a-z0-9._-]{0,99}$/D';

    private function __construct(public readonly string $provider, public readonly string $subject)
    {
    }

    /** @throws ContractViolation VALIDATION_FAILED */
    public static function of(string $provider, string $subject): self
    {
        if (preg_match(self::PROVIDER, $provider) !== 1) {
            throw ContractViolation::validation('An auth_ref provider is app:<id>, app-guest:<id> or an identity provider name.');
        }
        if ($subject === '' || \strlen($subject) > 200 || preg_match('/[\x00-\x20\x7f]/', $subject) === 1) {
            throw ContractViolation::validation('An auth_ref subject is 1–200 visible characters with no spaces.');
        }

        return new self($provider, $subject);
    }

    public static function application(string $applicationId, string $subject): self
    {
        return self::of('app:' . $applicationId, $subject);
    }

    public static function guest(string $applicationId, string $subject): self
    {
        return self::of('app-guest:' . $applicationId, $subject);
    }

    /** @param array<string, mixed> $c */
    public static function fromContract(array $c): self
    {
        if (!\is_string($c['provider'] ?? null) || !\is_string($c['subject'] ?? null) || \count($c) !== 2) {
            throw ContractViolation::validation('An auth_ref has exactly a provider and a subject.');
        }

        return self::of($c['provider'], $c['subject']);
    }

    public function isGuest(): bool
    {
        return str_starts_with($this->provider, 'app-guest:');
    }

    /** @return array{provider: string, subject: string} */
    public function toContract(): array
    {
        return ['provider' => $this->provider, 'subject' => $this->subject];
    }

    public function equals(self $other): bool
    {
        return $this->provider === $other->provider && $this->subject === $other->subject;
    }
}
