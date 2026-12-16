<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Communications;

use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Error\ErrorCode;
use SiloKit\Contracts\Error\SiloKitException;
use SiloKit\Contracts\Time\Timestamp;

/**
 * Rules communications.whatsapp-* (D60 W6–W8), as pure functions, conformance-tested against
 * `conformance/vectors/channels.json`.
 */
final class WhatsAppRules
{
    public const WINDOW_SECONDS = 86400;

    private function __construct()
    {
    }

    /** Rule communications.whatsapp-window: less than 24 hours since the sender's last inbound message. */
    public static function windowOpen(?string $lastInboundAt, string $now): bool
    {
        if ($lastInboundAt === null) {
            return false;
        }
        $elapsed = self::micros($now) - self::micros($lastInboundAt);

        return $elapsed >= 0 && $elapsed < self::WINDOW_SECONDS * 1_000_000;
    }

    /**
     * Rules communications.whatsapp-window, -template and -content: throws when the content may not be sent now.
     *
     * @param array<string, mixed> $content contracts communications/whatsapp-content
     * @param list<array{name: string, language: string, category: string, parameter_count: int}> $templates registered on the connection
     * @throws SiloKitException WHATSAPP_WINDOW_CLOSED, VALIDATION_FAILED
     */
    public static function assertSendable(array $content, ?string $lastInboundAt, string $now, array $templates): void
    {
        if (($content['type'] ?? null) === 'template') {
            foreach ($templates as $t) {
                if ($t['name'] === $content['name'] && $t['language'] === $content['language']) {
                    if (!\in_array($t['category'], ['utility', 'authentication'], true) || $t['parameter_count'] !== \count($content['parameters'])) {
                        break;
                    }

                    return;
                }
            }
            throw ContractViolation::validation('The template is not registered on this connection with these parameters.');
        }
        $items = $content['buttons'] ?? $content['rows'] ?? [];
        $ids = array_map(static fn (array $i): string => (string) $i['id'], $items);
        if (\count($ids) !== \count(array_unique($ids))) {
            throw ContractViolation::validation('Button and row ids are unique within a message.');
        }
        if (!self::windowOpen($lastInboundAt, $now)) {
            throw new SiloKitException(ErrorCode::WhatsAppWindowClosed, 'Outside the 24-hour window only a registered template may be sent.');
        }
    }

    /** Rule communications.whatsapp-fallback: buttons or a list as numbered text. */
    public static function numberedText(#[\SensitiveParameter] array $content): string
    {
        if ($content['type'] === 'text') {
            return (string) $content['text'];
        }
        $items = $content['type'] === 'buttons' ? $content['buttons'] : $content['rows'];
        $lines = [(string) $content['body'], ''];
        foreach (array_values($items) as $n => $item) {
            $lines[] = ($n + 1) . '. ' . $item['title'] . (isset($item['description']) && $item['description'] !== '' ? ' - ' . $item['description'] : '');
        }

        return implode("\n", $lines);
    }

    /** The id a typed number stands for in numbered text, or null. */
    public static function numberedReply(array $content, string $text): ?string
    {
        $items = array_values($content['type'] === 'buttons' ? $content['buttons'] : $content['rows']);
        $t = trim($text);
        if ($t !== '' && ctype_digit($t) && (int) $t >= 1 && (int) $t <= \count($items)) {
            return (string) $items[(int) $t - 1]['id'];
        }

        return null;
    }

    /** A contracts common/timestamp (whole seconds or up to six decimals) as integer microseconds since the epoch. */
    private static function micros(string $timestamp): int
    {
        $at = Timestamp::parse($timestamp)->value;

        return $at->getTimestamp() * 1_000_000 + (int) $at->format('u');
    }
}
