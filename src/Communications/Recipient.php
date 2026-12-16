<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Communications;

use SiloKit\Contracts\Error\ContractViolation;

/**
 * A message's recipient (rule communications.recipient): an email address, trimmed and lowercased, or
 * an E.164 phone number (SMS and WhatsApp, D60). Only masked() and fingerprint() may leave the module: records, events, audit,
 * logs and errors never hold the address itself. Never serialized; dumps show the masked form.
 */
final class Recipient
{
    private const EMAIL = '/^[^@\s]+@[^@\s]+\.[^@\s]+$/D';
    private const E164 = '/^\+[1-9][0-9]{6,14}$/D';

    private function __construct(public readonly string $channel, private readonly string $value)
    {
    }

    /** @throws ContractViolation VALIDATION_FAILED */
    public static function of(string $channel, #[\SensitiveParameter] string $recipient): self
    {
        $value = trim($recipient);
        if ($channel === 'email') {
            $value = strtolower($value);
            if (\strlen($value) <= 254 && preg_match(self::EMAIL, $value) === 1) {
                return new self($channel, $value);
            }
            throw ContractViolation::validation('Not an email address.');
        }
        if (($channel === 'sms' || $channel === 'whatsapp') && preg_match(self::E164, $value) === 1) {
            return new self($channel, $value);
        }

        throw ContractViolation::validation(\in_array($channel, ['sms', 'whatsapp'], true) ? 'A phone number is in E.164 form, e.g. +27821234589.' : 'The channel is email, sms or whatsapp.');
    }

    /** The address itself: only for sealing and for the transport. */
    public function value(): string
    {
        return $this->value;
    }

    public function masked(): string
    {
        if ($this->channel === 'email') {
            [$local, $domain] = explode('@', $this->value, 2);
            $tld = substr($domain, strrpos($domain, '.') + 1);

            return "{$local[0]}***@{$domain[0]}***.{$tld}";
        }
        $digits = substr($this->value, 1);

        return '+' . substr($digits, 0, 2) . str_repeat('*', \strlen($digits) - 4) . substr($digits, -2);
    }

    /** `hmac-sha256:` HMAC-SHA256 of `<channel>:<recipient>` under the installation's fingerprint key (binary). */
    public function fingerprint(#[\SensitiveParameter] string $key): string
    {
        if (\strlen($key) < 32) {
            throw new \InvalidArgumentException('A fingerprint key has at least 32 bytes.');
        }

        return 'hmac-sha256:' . hash_hmac('sha256', "{$this->channel}:{$this->value}", $key);
    }

    public function __debugInfo(): array
    {
        return ['channel' => $this->channel, 'recipient' => $this->masked()];
    }

    public function __serialize(): array
    {
        throw new \LogicException('A recipient is never serialized; it is sealed.');
    }
}
