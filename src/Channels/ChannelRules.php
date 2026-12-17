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
 * functions, conformance-tested against `conformance/vectors/channels.json`. Images in: D67.
 */
final class ChannelRules
{
    public const DEFAULT_FLOOD_CAP_PER_MINUTE = 30;
    public const DEFAULT_RETENTION_DAYS = 90;
    public const FLOOD_WINDOW_SECONDS = 60;
    public const HANDLER_MAX_ATTEMPTS = 5;
    public const HANDLER_BACKOFF_BASE_SECONDS = 30;
    public const CLOSED = ['handled', 'capped', 'failed'];
    public const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
    public const DEFAULT_MAX_IMAGE_BYTES = 5 * 1024 * 1024;
    public const MIN_MAX_IMAGE_BYTES = 1024;
    public const MAX_MAX_IMAGE_BYTES = 16 * 1024 * 1024;
    public const MEDIA_MAX_REDIRECTS = 3;
    public const MEDIA_TIMEOUT_SECONDS = 15;
    /** Exact hosts, or a leading dot for any host under that domain (rule channels.media-fetch). */
    public const MEDIA_HOSTS = ['meta' => ['graph.facebook.com', 'lookaside.fbsbx.com'], 'twilio' => ['api.twilio.com', '.twiliocdn.com']];
    private const E164 = '/^\+[1-9][0-9]{6,14}$/D';
    private const TWILIO_MEDIA_URL = '#^https://api\.twilio\.com/2010-04-01/Accounts/(AC[0-9a-f]{32})/Messages/([A-Z]{2}[0-9a-f]{32})/Media/(ME[0-9a-f]{32})$#D';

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
     * An image's message also has `media`: {ref, sha256|null}, the part that stays sealed and never reaches the handler.
     *
     * @return array{messages: list<array{provider_message_ref: string, sender: string, provider_sent_at: string, content: array<string, mixed>, media?: array{ref: string, sha256: ?string}}>,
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
                    $message = [
                        'provider_message_ref' => (string) $m['id'],
                        'sender' => self::normaliseSender('meta', (string) $m['from']),
                        'provider_sent_at' => self::iso((int) $m['timestamp']),
                        'content' => self::metaContent($m),
                    ];
                    if ($message['content']['type'] === 'image') {
                        $message['media'] = self::metaImage($m['image']);
                    }
                    $messages[] = $message;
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
        $media = null;
        if ((int) ($params['NumMedia'] ?? '0') > 0) {
            $media = self::twilioImage($params);
            $body = (string) ($params['Body'] ?? '');
            $content = $media !== null
                ? ['type' => 'image', 'content_type' => $params['MediaContentType0'], 'size' => null, 'caption' => $body !== '' ? $body : null]
                : ['type' => 'unsupported', 'provider_type' => 'media'];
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

        $message = [
            'provider_message_ref' => (string) $params['MessageSid'],
            'sender' => self::normaliseSender('twilio', (string) ($params['From'] ?? '')),
            'provider_sent_at' => $receivedAt,
            'content' => $content,
        ];
        if ($media !== null) {
            $message['media'] = $media;
        }

        return ['messages' => [$message], 'failures' => []];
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

    /** Rule channels.media-sniff: a Silo's max_image_bytes is 1 KiB to 16 MiB. */
    public static function checkMaxImageBytes(int $bytes): void
    {
        if ($bytes < self::MIN_MAX_IMAGE_BYTES || $bytes > self::MAX_MAX_IMAGE_BYTES) {
            throw ContractViolation::validation('max_image_bytes is 1024 to 16777216.');
        }
    }

    /** Rule channels.media-fetch: by the handler's principal, for an image, while handed on with its reference. */
    public static function assertMediaFetchable(bool $callerIsHandler, string $contentType, string $status, bool $refPresent): void
    {
        if (!$callerIsHandler) {
            throw new SiloKitException(ErrorCode::PolicyDenied);
        }
        if ($contentType !== 'image') {
            throw ContractViolation::validation('Only an image has media to fetch.');
        }
        if ($status !== 'handed_on' || !$refPresent) {
            throw new SiloKitException(ErrorCode::MediaUnavailable);
        }
    }

    /** Rule channels.media-fetch: https, port 443, no user info, a host on the provider's list. */
    public static function mediaUrlAllowed(string $provider, string $url): bool
    {
        $parts = parse_url($url);
        if ($parts === false || ($parts['scheme'] ?? null) !== 'https' || isset($parts['user']) || isset($parts['pass'])
            || (isset($parts['port']) && $parts['port'] !== 443) || !isset($parts['host']) || preg_match('/[\s\\\\]/', $url) === 1) {
            return false;
        }
        $host = rtrim(strtolower($parts['host']), '.');
        foreach (self::MEDIA_HOSTS[$provider] ?? [] as $allowed) {
            if (str_starts_with($allowed, '.') ? (str_ends_with($host, $allowed) && \strlen($host) > \strlen($allowed)) : $host === $allowed) {
                return true;
            }
        }

        return false;
    }

    /**
     * Rule channels.media-fetch: the first URL and every redirect, at most three, each on the list.
     *
     * @param list<string> $chain
     */
    public static function assertMediaRedirects(string $provider, array $chain): void
    {
        if (\count($chain) - 1 > self::MEDIA_MAX_REDIRECTS) {
            throw new SiloKitException(ErrorCode::MediaRefused);
        }
        foreach ($chain as $url) {
            if (!self::mediaUrlAllowed($provider, $url)) {
                throw new SiloKitException(ErrorCode::MediaRefused);
            }
        }
    }

    /** Rule channels.media-sniff: the image type the first bytes show, or null. */
    public static function sniffImage(string $head): ?string
    {
        return match (true) {
            str_starts_with($head, "\xFF\xD8\xFF") => 'image/jpeg',
            str_starts_with($head, "\x89PNG\r\n\x1A\n") => 'image/png',
            \strlen($head) >= 12 && str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WEBP' => 'image/webp',
            default => null,
        };
    }

    /**
     * Rule channels.media-sniff, once the bytes are read: within the cap, the claimed type, Meta's hash.
     *
     * @return array{content_type: string, size: int, sha256: string}
     */
    public static function mediaCheck(string $claimed, string $head, int $size, int $cap, string $sha256, ?string $expectedSha256 = null): array
    {
        $sniffed = self::sniffImage($head);
        if ($size < 1 || $size > $cap || $sniffed === null || $sniffed !== $claimed
            || ($expectedSha256 !== null && !hash_equals($expectedSha256, $sha256))) {
            throw new SiloKitException(ErrorCode::MediaRefused);
        }

        return ['content_type' => $sniffed, 'size' => $size, 'sha256' => $sha256];
    }

    /**
     * The sealed part of a Meta image: the media id and Meta's SHA-256 as hex (Meta may send Base64), or null.
     *
     * @return array{ref: string, sha256: ?string}|null
     */
    private static function metaImage(mixed $image): ?array
    {
        if (!\is_array($image) || !\in_array($image['mime_type'] ?? null, self::IMAGE_TYPES, true)) {
            return null;
        }
        $ref = $image['id'] ?? null;
        if (!\is_string($ref) || preg_match('/^[0-9]{1,32}$/D', $ref) !== 1) {
            return null;
        }
        $digest = $image['sha256'] ?? null;
        if ($digest === null) {
            return ['ref' => $ref, 'sha256' => null];
        }
        if (!\is_string($digest)) {
            return null;
        }
        if (preg_match('/^[0-9a-fA-F]{64}$/D', $digest) === 1) {
            return ['ref' => $ref, 'sha256' => strtolower($digest)];
        }
        $raw = preg_match('#^[A-Za-z0-9+/]{43}=$#D', $digest) === 1 ? base64_decode($digest, true) : false;

        return $raw !== false && \strlen($raw) === 32 ? ['ref' => $ref, 'sha256' => bin2hex($raw)] : null;
    }

    /**
     * The sealed part of a Twilio image: its media URL, this account's and this message's, or null.
     *
     * @param array<string, string> $params
     * @return array{ref: string, sha256: null}|null
     */
    private static function twilioImage(array $params): ?array
    {
        if (($params['NumMedia'] ?? null) !== '1' || !\in_array($params['MediaContentType0'] ?? null, self::IMAGE_TYPES, true)) {
            return null;
        }
        $url = (string) ($params['MediaUrl0'] ?? '');
        if (preg_match(self::TWILIO_MEDIA_URL, $url, $m) !== 1 || $m[1] !== ($params['AccountSid'] ?? null) || $m[2] !== ($params['MessageSid'] ?? null)) {
            return null;
        }

        return ['ref' => $url, 'sha256' => null];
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

        if ($type === 'image' && self::metaImage($m['image'] ?? null) !== null) {
            $caption = (string) ($m['image']['caption'] ?? '');

            return ['type' => 'image', 'content_type' => $m['image']['mime_type'], 'size' => null, 'caption' => $caption !== '' ? $caption : null];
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
