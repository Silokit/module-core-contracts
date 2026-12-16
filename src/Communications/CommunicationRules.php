<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Communications;

use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Error\ErrorCode;
use SiloKit\Contracts\Error\SiloKitException;
use SiloKit\Contracts\Identifier\SiloId;
use SiloKit\Contracts\Json\CanonicalJson;

/**
 * The communications rules JSON Schema cannot express (contracts `conformance/README.md`
 * communications.*, D46), as pure functions, conformance-tested against
 * `conformance/vectors/communications.json`.
 */
final class CommunicationRules
{
    public const DEFAULT_DAILY_CAP = 10;
    public const DEFAULT_RETENTION_DAYS = 90;
    public const MAX_ATTEMPTS = 5;
    public const BACKOFF_BASE_SECONDS = 240;
    public const CLOSED = ['sent', 'given_up', 'expired', 'suppressed', 'dropped'];

    private function __construct()
    {
    }

    /** Rule communications.retry: seconds until the next attempt, or null: give up. */
    public static function retryDelay(int $failures): ?int
    {
        if ($failures < 1) {
            throw ContractViolation::validation('A retry follows at least one failed attempt.');
        }

        return $failures >= self::MAX_ATTEMPTS ? null : self::BACKOFF_BASE_SECONDS * 2 ** ($failures - 1);
    }

    /** Rule communications.cap: whether one more message may go to a recipient today. */
    /**
     * Rule communications.person (D62): a PERSON named as a recipient is reached at their active bound phone, from a
     * Silo where they hold a PERSONA or, for WhatsApp, on a connection they have written to. One code for every
     * refusal, so the answer says nothing about the PERSON.
     *
     * @throws SiloKitException RECIPIENT_UNAVAILABLE
     * @throws ContractViolation VALIDATION_FAILED for email
     */
    public static function assertPersonReachable(string $channel, bool $boundPhone, bool $holdsPersona, bool $hasWritten): void
    {
        if ($channel !== 'sms' && $channel !== 'whatsapp') {
            throw ContractViolation::validation('Only an SMS or WhatsApp message is addressed to a PERSON.');
        }
        if (!$boundPhone || !($holdsPersona || ($channel === 'whatsapp' && $hasWritten))) {
            throw new SiloKitException(ErrorCode::RecipientUnavailable, 'This PERSON cannot be reached from here.');
        }
    }

    public static function capAdmits(int $admittedToday, int $cap): bool
    {
        return $admittedToday < $cap;
    }

    /** Rule communications.sealing: the Silo's 32-byte sealing key (binary), from the vault secret. */
    public static function sealKey(#[\SensitiveParameter] string $secret, SiloId $silo): string
    {
        if (\strlen($secret) < 32) {
            throw new \InvalidArgumentException('A sealing secret has at least 32 bytes.');
        }

        return hash_hkdf('sha256', $secret, 32, "silokit.communications.seal.v1:{$silo->value}");
    }

    /**
     * Rule communications.sealing: what a sealed part is bound to.
     *
     * @param array<string, mixed> $message at least message_id, silo_id, channel, purpose, expires_at, key_id
     */
    public static function associatedData(array $message): string
    {
        $bound = [];
        foreach (['message_id', 'silo_id', 'channel', 'purpose', 'expires_at', 'key_id'] as $field) {
            if (!\array_key_exists($field, $message)) {
                throw ContractViolation::validation("A sealed message is bound to its {$field}.");
            }
            $bound[$field] = $message[$field];
        }

        return CanonicalJson::encode($bound);
    }
}
