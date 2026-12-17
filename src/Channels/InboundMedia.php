<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Channels;

use SiloKit\Contracts\Identifier\Id;

/**
 * Contracts channels/inbound-media and the bytes (D67 I3, rule channels.media-sniff): one image from an inbound
 * message, read in full, checked and returned unchanged. The type is the sniffed one; the SHA-256 is of the
 * bytes as the provider served them. Never the provider's reference. Closing the stream deletes the temporary
 * copy; the application stores the bytes itself (I6). Never serialized.
 */
final class InboundMedia
{
    /** @var resource|null */
    private $stream;

    /** @param resource $stream readable, positioned at the start */
    public function __construct(
        public readonly Id $inboundId,
        public readonly string $contentType,
        public readonly int $size,
        public readonly string $sha256,
        $stream,
    ) {
        if (!\is_resource($stream)) {
            throw new \InvalidArgumentException('InboundMedia needs an open stream.');
        }
        if (!\in_array($contentType, ChannelRules::IMAGE_TYPES, true) || $size < 1 || preg_match('/^[0-9a-f]{64}$/D', $sha256) !== 1) {
            throw new \InvalidArgumentException('InboundMedia is a checked JPEG, PNG or WebP image.');
        }
        $this->stream = $stream;
    }

    /** @return resource the bytes; read it before close() */
    public function stream()
    {
        if ($this->stream === null) {
            throw new \LogicException('The media stream is closed.');
        }

        return $this->stream;
    }

    /** The bytes as a string; at most the Silo's max_image_bytes. */
    public function contents(): string
    {
        $stream = $this->stream();
        rewind($stream);

        return (string) stream_get_contents($stream);
    }

    public function close(): void
    {
        if ($this->stream !== null) {
            fclose($this->stream);
            $this->stream = null;
        }
    }

    /** @return array{inbound_id: string, content_type: string, size: int, sha256: string} contracts channels/inbound-media */
    public function toArray(): array
    {
        return ['inbound_id' => $this->inboundId->value, 'content_type' => $this->contentType, 'size' => $this->size, 'sha256' => $this->sha256];
    }

    public function __destruct()
    {
        $this->close();
    }

    public function __serialize(): array
    {
        throw new \LogicException('Inbound media is never serialized.');
    }
}
