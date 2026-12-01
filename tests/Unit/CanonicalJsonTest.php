<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Json\CanonicalJson;

final class CanonicalJsonTest extends TestCase
{
    public function testEscapingFollowsRfc8785(): void
    {
        // Control characters: short escapes where JCS has them, else lowercase \u00xx.
        self::assertSame('"\b\t\n\f\r\u0000\u001f"', CanonicalJson::encode("\x08\t\n\x0c\r\x00\x1f"));
        // Slash, non-ASCII and the line separators stay literal.
        self::assertSame("\"a/b é \u{2028}\u{2029} 🙂\"", CanonicalJson::encode("a/b é \u{2028}\u{2029} 🙂"));
        self::assertSame('"\"\\\\"', CanonicalJson::encode('"\\'));
    }

    public function testKeysSortByUtf16CodeUnitsNotBytes(): void
    {
        // U+FB01 (UTF-16 0xFB01) sorts after U+1F600 (UTF-16 surrogate 0xD83D), unlike UTF-8 byte order.
        $json = CanonicalJson::encode(["\u{FB01}" => 1, "\u{1F600}" => 2, 'a' => 3]);
        self::assertSame("{\"a\":3,\"\u{1F600}\":2,\"\u{FB01}\":1}", $json);
    }

    public function testNumericStringKeysStayStrings(): void
    {
        self::assertSame('{"1":true,"10":false,"2":null}', CanonicalJson::encode(['2' => null, '10' => false, '1' => true]));
    }

    public function testEmptyObjectAndListDiffer(): void
    {
        self::assertSame('{"l":[],"o":{}}', CanonicalJson::encode(['o' => new \stdClass(), 'l' => []]));
    }

    public function testRejectsUnsafeIntegersFloatsAndInvalidUtf8(): void
    {
        foreach ([2 ** 53, 0.1, "\xff", ["\xff" => 1], NAN] as $bad) {
            try {
                CanonicalJson::encode($bad);
                self::fail('Expected rejection of ' . var_export($bad, true));
            } catch (ContractViolation) {
                $this->addToAssertionCount(1);
            }
        }
        self::assertSame('9007199254740991', CanonicalJson::encode(9_007_199_254_740_991));
    }
}
