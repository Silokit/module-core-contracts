<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Channels;

/**
 * A provider's request as received, framework-neutral. `query` and `form` keep the provider's own names
 * (`hub.mode`, not PHP's `hub_mode`). `rawBody` is the exact bytes received: Meta signs them.
 */
final class WebhookRequest
{
    /**
     * @param array<string, string> $headers lowercase names
     * @param array<string, string> $query
     * @param array<string, string> $form a form post's fields (Twilio)
     */
    public function __construct(
        public readonly string $method,
        public readonly array $headers,
        public readonly array $query,
        #[\SensitiveParameter] public readonly string $rawBody,
        #[\SensitiveParameter] public readonly array $form = [],
    ) {
    }

    public function header(string $name): string
    {
        return $this->headers[strtolower($name)] ?? '';
    }

    /** Parses a query string keeping dots in names, unlike PHP's parse_str. @return array<string, string> */
    public static function parseQuery(string $query): array
    {
        $out = [];
        foreach (explode('&', $query) as $pair) {
            if ($pair === '') {
                continue;
            }
            [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $out[urldecode($name)] = urldecode($value);
        }

        return $out;
    }

    public function __debugInfo(): array
    {
        return ['method' => $this->method, 'bytes' => \strlen($this->rawBody)];
    }
}
