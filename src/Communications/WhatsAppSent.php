<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Communications;

/** A provider accepted a WhatsApp message: its id, and whether lists and buttons went as numbered text. */
final class WhatsAppSent
{
    public function __construct(
        public readonly ?string $providerMessageId,
        public readonly string $renderedAs = 'native',
    ) {
        if (!\in_array($renderedAs, ['native', 'numbered_text'], true)) {
            throw new \InvalidArgumentException('rendered_as is native or numbered_text.');
        }
    }
}
