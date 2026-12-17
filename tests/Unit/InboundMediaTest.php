<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SiloKit\Contracts\Channels\InboundMedia;
use SiloKit\Contracts\Identifier\Id;
use SiloKit\Contracts\Identifier\IdType;

/** D67: the fetched image as handed to the application. */
final class InboundMediaTest extends TestCase
{
    private static function media(string $bytes = "\xFF\xD8\xFFjpeg"): InboundMedia
    {
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, $bytes);
        rewind($stream);

        return new InboundMedia(Id::generate(IdType::InboundMessage), 'image/jpeg', \strlen($bytes), hash('sha256', $bytes), $stream);
    }

    public function testCarriesTheBytesUnchangedAndTheContractFields(): void
    {
        $media = self::media();
        self::assertSame("\xFF\xD8\xFFjpeg", $media->contents());
        self::assertSame(['inbound_id', 'content_type', 'size', 'sha256'], array_keys($media->toArray()));
        self::assertSame(hash('sha256', "\xFF\xD8\xFFjpeg"), $media->toArray()['sha256']);
    }

    public function testClosedStreamCannotBeRead(): void
    {
        $media = self::media();
        $media->close();
        $this->expectException(\LogicException::class);
        $media->stream();
    }

    public function testRefusesAnUncheckedType(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new InboundMedia(Id::generate(IdType::InboundMessage), 'image/gif', 3, str_repeat('a', 64), fopen('php://temp', 'r'));
    }

    public function testIsNeverSerialized(): void
    {
        $this->expectException(\LogicException::class);
        serialize(self::media());
    }
}
