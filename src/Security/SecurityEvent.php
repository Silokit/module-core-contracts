<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Security;

use SiloKit\Contracts\Identifier\SiloId;
use SiloKit\Contracts\Money\Money;

/**
 * The vocabulary Core and modules use to tell Sniffer Dog what happened (v12 smells 1, 2, 4–8, 12).
 * Use these constructors instead of free strings: a misspelt type or attribute would make a rule
 * silently never count. CATALOG lists every type with the attributes it always carries, and
 * module-security tests that every default rule counts by an attribute its signal carries.
 *
 * Attribute values are identifiers (ids, phone numbers, addresses, device ids, token ids), never
 * secrets: pass a token's id (jti), never the token. Sniffer Dog hashes values before storing them.
 */
final class SecurityEvent
{
    /** type => attributes always present (optional ones are added when known) */
    public const CATALOG = [
        'request' => ['ip'],
        'silo_access_denied' => ['principal'],
        'policy_denied' => ['principal'],
        'login_failed' => ['account', 'ip'],
        'otp_failed' => ['phone', 'ip'],
        'signup' => ['ip'],
        'token_used' => ['token', 'ip', 'device'],
        'order_created' => ['account', 'ip'],
        'payout_requested' => ['principal'],
        'refund_requested' => ['principal'],
        'webhook_rejected' => ['endpoint'],
    ];

    /** @param array<string, string> $attributes */
    private function __construct(public readonly string $type, public readonly array $attributes, public readonly ?Money $amount = null)
    {
        // Required attributes are guaranteed by the named constructors (SecurityEventTest checks each against CATALOG).
        foreach ($attributes as $key => $value) {
            if (trim($value) === '' || \strlen($value) > 256) {
                throw new \InvalidArgumentException("{$type}.{$key} must be 1–256 characters.");
            }
        }
    }

    public function reportTo(SecuritySignals $signals, ?SiloId $siloId): SignalDecision
    {
        return $signals->observe($this->type, $siloId, $this->attributes, $this->amount);
    }

    public static function request(string $ip, ?string $endpoint = null): self
    {
        return new self('request', self::with(['ip' => $ip], ['endpoint' => $endpoint]));
    }

    public static function siloAccessDenied(string $principal, ?string $ip = null): self
    {
        return new self('silo_access_denied', self::with(['principal' => $principal], ['ip' => $ip]));
    }

    public static function policyDenied(string $principal): self
    {
        return new self('policy_denied', ['principal' => $principal]);
    }

    public static function loginFailed(string $account, string $ip, ?string $device = null): self
    {
        return new self('login_failed', self::with(['account' => $account, 'ip' => $ip], ['device' => $device]));
    }

    public static function otpFailed(string $phone, string $ip): self
    {
        return new self('otp_failed', ['phone' => $phone, 'ip' => $ip]);
    }

    public static function signup(string $ip, ?string $device = null, ?string $phone = null): self
    {
        return new self('signup', self::with(['ip' => $ip], ['device' => $device, 'phone' => $phone]));
    }

    /** Every use of an access token, by its id (jti). Smell 2: reuse from another address and device. */
    public static function tokenUsed(string $tokenId, string $ip, string $device): self
    {
        return new self('token_used', ['token' => $tokenId, 'ip' => $ip, 'device' => $device]);
    }

    public static function orderCreated(string $account, string $ip, ?string $device = null): self
    {
        return new self('order_created', self::with(['account' => $account, 'ip' => $ip], ['device' => $device]));
    }

    public static function payoutRequested(string $principal, Money $amount, ?string $wallet = null): self
    {
        return new self('payout_requested', self::with(['principal' => $principal], ['wallet' => $wallet]), $amount);
    }

    public static function refundRequested(string $principal, Money $amount, ?string $order = null): self
    {
        return new self('refund_requested', self::with(['principal' => $principal], ['order' => $order]), $amount);
    }

    public static function webhookRejected(string $endpoint, ?string $ip = null): self
    {
        return new self('webhook_rejected', self::with(['endpoint' => $endpoint], ['ip' => $ip]));
    }

    /** @param array<string, string> $required @param array<string, ?string> $optional @return array<string, string> */
    private static function with(array $required, array $optional): array
    {
        return $required + array_filter($optional, static fn (?string $v): bool => $v !== null);
    }
}
