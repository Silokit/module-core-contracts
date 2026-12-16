<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Channels;

use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Error\ErrorCode;
use SiloKit\Contracts\Error\SiloKitException;
use SiloKit\Contracts\Identifier\SiloId;
use SiloKit\Contracts\Json\CanonicalJson;
use SiloKit\Contracts\Time\Timestamp;

/**
 * The channels rules JSON Schema cannot express (contracts `conformance/README.md` channels.*, D60), as pure
 * functions, conformance-tested against `conformance/vectors/channels.json`.
 */
final class ChannelRules
{
    public const DEFAULT_FLOOD_CAP_PER_MINUTE = 30;
    public const DEFAULT_RETENTION_DAYS = 90;
    public const FLOOD_WINDOW_SECONDS = 60;
    public const HANDLER_MAX_ATTEMPTS = 5;
    public const HANDLER_BACKOFF_BASE_SECONDS = 30;
    public const CLOSED = ['handled', 'capped', 'failed'];
    private const E164 = '/^\+[1-9][0-9]{6,14}$/D';

    private function __construct()
    {
    }

    /** Rule channels.signature-meta: `sha256=` and the hex HMAC-SHA256 of the raw body. */
    public static function metaSignature(#[\SensitiveParameter] string $appSecret, string $rawBody): string
    {
        if ($appSecret === '') {
            throw self::rejected();
        }

        return 'sha256=' . hash_hmac('sha256', $rawBody, $appSecret);
    }

    /**
     * Rule channels.signature-twilio: Base64 HMAC-SHA1 of the configured URL and each POST name and value, sorted by name.
     *
     * @param array<string, string> $params
     */
    public static function twilioSignature(#[\SensitiveParameter] string $authToken, string $url, array $params): string
    {
        if ($authToken === '') {
            throw self::rejected();
        }
        ksort($params, SORT_STRING);
        $data = $url;
        foreach ($params as $name => $value) {
            $data .= $name . $value;
        }

        return base64_encode(hash_hmac('sha1', $data, $authToken, true));
    }

    /**
     * Constant time; a missing secret or header refuses with WEBHOOK_REJECTED.
     *
     * @param array<string, string> $params Twilio's POST form
     */
    public static function verifySignature(string $provider, #[\SensitiveParameter] string $secret, string $header,
        string $rawBody = '', string $url = '', array $params = []): void
    {
        if ($secret === '' || $header === '') {
            throw self::rejected();
        }
        $expected = match ($provider) {
            'meta' => self::metaSignature($secret, $rawBody),
            'twilio' => self::twilioSignature($secret, $url, $params),
            default => throw self::rejected(),
        };
        if (!hash_equals($expected, $header)) {
            throw self::rejected();
        }
    }

    /**
     * Rule channels.handshake: the challenge to answer, only for mode subscribe and the configured token.
     *
     * @param array<string, string> $query with Meta's dotted names (`hub.mode`, not PHP's `hub_mode`)
     */
    public static function metaHandshake(#[\SensitiveParameter] string $verifyToken, array $query): string
    {
        $challenge = (string) ($query['hub.challenge'] ?? '');
        if ($verifyToken === '' || ($query['hub.mode'] ?? null) !== 'subscribe' || $challenge === ''
            || !hash_equals($verifyToken, (string) ($query['hub.verify_token'] ?? ''))) {
            throw self::rejected();
        }

        return $challenge;
    }

    /** Rule channels.sender: Meta's digits or Twilio's `whatsapp:+…` as E.164. */
    public static function normaliseSender(string $provider, #[\SensitiveParameter] string $raw): string
    {
        $value = $raw;
        if ($provider === 'twilio') {
            if (!str_starts_with($value, 'whatsapp:')) {
                throw ContractViolation::validation('A Twilio WhatsApp sender starts with whatsapp:.');
            }
            $value = substr($value, 9);
        } elseif ($provider === 'meta') {
            if (!ctype_digit($value)) {
                throw ContractViolation::validation('A Meta sender is digits only.');
            }
            $value = '+' . $value;
        }
        if (preg_match(self::E164, $value) !== 1) {
            throw ContractViolation::validation('The sender is not an E.164 number.');
        }

        return $value;
    }

    /**
     * Rule channels.normalise for a Meta payload: messages and delivery failures for this number.
     *
     * @param array<string, mixed> $payload the decoded JSON body
     * @return array{messages: list<array{provider_message_ref: string, sender: string, provider_sent_at: string, content: array<string, mixed>}>,
     *               failures: list<array{provider_message_id: string, code: string, failed_at: string}>}
     */
    public static function normaliseMeta(#[\SensitiveParameter] array $payload, string $phoneNumberId): array
    {
        if (($payload['object'] ?? null) !== 'whatsapp_business_account') {
            throw self::rejected();
        }
        $messages = [];
        $failures = [];
        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                if (($change['field'] ?? null) !== 'messages') {
                    continue;
                }
                $value = (array) ($change['value'] ?? []);
                if ((string) ($value['metadata']['phone_number_id'] ?? '') !== $phoneNumberId) {
                    throw self::rejected();
                }
                foreach ((array) ($value['messages'] ?? []) as $m) {
                    $messages[] = [
                        'provider_message_ref' => (string) $m['id'],
                        'sender' => self::normaliseSender('meta', (string) $m['from']),
                        'provider_sent_at' => self::iso((int) $m['timestamp']),
                        'content' => self::metaContent($m),
                    ];
                }
                foreach ((array) ($value['statuses'] ?? []) as $s) {
                    if (($s['status'] ?? null) === 'failed') {
                        $failures[] = [
                            'provider_message_id' => (string) $s['id'],
                            'code' => (string) ($s['errors'][0]['code'] ?? 'unknown'),
                            'failed_at' => self::iso((int) $s['timestamp']),
                        ];
                    }
                }
            }
        }

        return ['messages' => $messages, 'failures' => $failures];
    }

    /**
     * Rule channels.normalise for a Twilio form post: one message or one status callback.
     *
     * @param array<string, string> $params
     * @return array{messages: list<array<string, mixed>>, failures: list<array{provider_message_id: string, code: string, failed_at: string}>}
     */
    public static function normaliseTwilio(#[\SensitiveParameter] array $params, string $number, string $receivedAt): array
    {
        if (($params['To'] ?? null) !== 'whatsapp:' . $number) {
            throw self::rejected();
        }
        if (isset($params['MessageStatus'])) {
            if (\in_array($params['MessageStatus'], ['failed', 'undelivered'], true)) {
                $code = (string) ($params['ErrorCode'] ?? '');

                return ['messages' => [], 'failures' => [['provider_message_id' => (string) $params['MessageSid'], 'code' => $code !== '' ? $code : 'unknown', 'failed_at' => $receivedAt]]];
            }

            return ['messages' => [], 'failures' => []];
        }
        if ((int) ($params['NumMedia'] ?? '0') > 0) {
            $content = ['type' => 'unsupported', 'provider_type' => 'media'];
        } elseif (($params['ButtonPayload'] ?? '') !== '') {
            $content = ['type' => 'reply', 'reply_id' => $params['ButtonPayload'], 'title' => (string) ($params['ButtonText'] ?? '')];
        } elseif (($params['Latitude'] ?? '') !== '' && ($params['Longitude'] ?? '') !== '') {
            $label = (string) ($params['Label'] ?? '');
            $content = ['type' => 'location', 'latitude' => (float) $params['Latitude'], 'longitude' => (float) $params['Longitude'], 'name' => $label !== '' ? $label : null];
        } elseif (($params['Body'] ?? '') !== '') {
            $content = ['type' => 'text', 'text' => $params['Body']];
        } else {
            $content = ['type' => 'unsupported', 'provider_type' => 'unknown'];
        }

        return ['messages' => [[
            'provider_message_ref' => (string) $params['MessageSid'],
            'sender' => self::normaliseSender('twilio', (string) ($params['From'] ?? '')),
            'provider_sent_at' => $receivedAt,
            'content' => $content,
        ]], 'failures' => []];
    }

    /**
     * Rule channels.flood-cap: whether a message is handed on, given when the sender's earlier ones arrived.
     *
     * @param list<string> $receivedAt timestamps
     */
    public static function floodAdmits(array $receivedAt, string $now, int $cap): bool
    {
        $n = self::micros($now);
        $count = 0;
        foreach ($receivedAt as $t) {
            $e = self::micros($t);
            if ($e > $n - self::FLOOD_WINDOW_SECONDS * 1_000_000 && $e <= $n) {
                ++$count;
            }
        }

        return $count < $cap;
    }

    /**
     * Rule channels.sender-order: the one message of a sender that may be handed on now, or null.
     *
     * @param list<array{inbound_id: string, status: string, provider_sent_at: string, received_at: string}> $messages
     */
    public static function nextForSender(array $messages): ?string
    {
        $open = [];
        foreach ($messages as $m) {
            if ($m['status'] === 'handed_on') {
                return null;
            }
            if ($m['status'] === 'received' || $m['status'] === 'retrying') {
                $open[] = $m;
            }
        }
        if ($open === []) {
            return null;
        }
        usort($open, static fn (array $a, array $b): int => [self::micros($a['provider_sent_at']), self::micros($a['received_at']), $a['inbound_id']]
            <=> [self::micros($b['provider_sent_at']), self::micros($b['received_at']), $b['inbound_id']]);

        return $open[0]['inbound_id'];
    }

    /** Rule channels.handler-retry: seconds until the next hand-off, or null: the message fails. */
    public static function handlerRetryDelay(int $failures): ?int
    {
        if ($failures < 1) {
            throw ContractViolation::validation('A retry follows at least one failed hand-off.');
        }

        return $failures >= self::HANDLER_MAX_ATTEMPTS ? null : self::HANDLER_BACKOFF_BASE_SECONDS * 2 ** ($failures - 1);
    }

    /** Rule channels.assertion: a test connection never asserts where live money is enabled. */
    public static function assertionAllowed(string $mode, bool $liveMoneyEnabled): bool
    {
        return $mode === 'live' || !$liveMoneyEnabled;
    }

    /** Rule channels.sealing: the Silo's 32-byte sealing key for inbound messages (binary). */
    public static function sealKey(#[\SensitiveParameter] string $secret, SiloId $silo): string
    {
        if (\strlen($secret) < 32) {
            throw new \InvalidArgumentException('A sealing secret has at least 32 bytes.');
        }

        return hash_hkdf('sha256', $secret, 32, "silokit.channels.seal.v1:{$silo->value}");
    }

    /**
     * What an inbound sealed part is bound to.
     *
     * @param array<string, mixed> $message at least inbound_id, silo_id, connection_id, provider_message_ref, key_id
     */
    public static function associatedData(array $message): string
    {
        $bound = [];
        foreach (['inbound_id', 'silo_id', 'connection_id', 'provider_message_ref', 'key_id'] as $field) {
            if (!\array_key_exists($field, $message)) {
                throw ContractViolation::validation("A sealed inbound message is bound to its {$field}.");
            }
            $bound[$field] = $message[$field];
        }

        return CanonicalJson::encode($bound);
    }

    /** @param array<string, mixed> $m */
    private static function metaContent(array $m): array
    {
        $type = $m['type'] ?? null;
        if ($type === 'text') {
            return ['type' => 'text', 'text' => (string) $m['text']['body']];
        }
        if ($type === 'interactive') {
            $kind = $m['interactive']['type'] ?? null;
            if ($kind === 'button_reply' || $kind === 'list_reply') {
                $r = $m['interactive'][$kind];

                return ['type' => 'reply', 'reply_id' => (string) $r['id'], 'title' => (string) ($r['title'] ?? '')];
            }
        }
        if ($type === 'button') {
            return ['type' => 'reply', 'reply_id' => (string) $m['button']['payload'], 'title' => (string) ($m['button']['text'] ?? '')];
        }
        if ($type === 'location') {
            $l = $m['location'];

            return ['type' => 'location', 'latitude' => $l['latitude'] + 0.0, 'longitude' => $l['longitude'] + 0.0, 'name' => isset($l['name']) ? (string) $l['name'] : null];
        }

        return ['type' => 'unsupported', 'provider_type' => \is_string($type) && preg_match('/^[a-z_]{1,32}$/D', $type) === 1 ? $type : 'unknown'];
    }

    /** A contracts common/timestamp (whole seconds or up to six decimals) as integer microseconds since the epoch. */
    private static function micros(string $timestamp): int
    {
        $at = Timestamp::parse($timestamp)->value;

        return $at->getTimestamp() * 1_000_000 + (int) $at->format('u');
    }

    private static function iso(int $epoch): string
    {
        return gmdate('Y-m-d\TH:i:s\Z', $epoch);
    }

    private static function rejected(): SiloKitException
    {
        return new SiloKitException(ErrorCode::WebhookRejected);
    }
}
