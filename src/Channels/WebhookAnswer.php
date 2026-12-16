<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Channels;

/** What the webhook answers: 200 with a body (Meta's challenge, or empty), or a refusal with no detail. */
final class WebhookAnswer
{
    public function __construct(
        public readonly int $status,
        public readonly string $body = '',
        public readonly string $contentType = 'text/plain',
    ) {
    }

    public static function ok(string $body = ''): self
    {
        return new self(200, $body);
    }
}
