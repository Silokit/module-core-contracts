<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Tests\Conformance;

use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Localization\LocaleFormat;
use SiloKit\Contracts\Localization\LocaleRules;

/** Rules localization.* against `conformance/vectors/localization.json` (D50). */
final class LocalizationVectorsTest extends ContractsTestCase
{
    /** @return array<string, mixed> */
    private static function v(): array
    {
        return self::json('conformance/vectors/localization.json');
    }

    /** Runs $fn; returns its value, or 'ERROR:<code>' when it refuses. */
    private static function outcome(callable $fn): mixed
    {
        try {
            return $fn();
        } catch (ContractViolation $e) {
            return 'ERROR:' . $e->errorCode->value;
        }
    }

    private static function expected(array $case, string $field): mixed
    {
        return isset($case['error']) ? 'ERROR:' . $case['error'] : $case[$field];
    }

    public function testTagsSupportedListsAndDirection(): void
    {
        $v = self::v();
        foreach ($v['tags'] as $c) {
            self::assertSame(self::expected($c, 'canonical'), self::outcome(fn () => LocaleRules::canonical($c['tag'])), $c['name']);
        }
        foreach ($v['supported'] as $c) {
            self::assertSame(self::expected($c, 'supported'), self::outcome(fn () => LocaleRules::checkSupported($c['default'], $c['supported'])), $c['name']);
        }
        foreach ($v['direction'] as $c) {
            self::assertSame($c['direction'], LocaleRules::direction($c['tag']), $c['tag']);
        }
    }

    public function testAcceptLanguageResolutionAndFallback(): void
    {
        $v = self::v();
        foreach ($v['accept_language'] as $c) {
            self::assertSame($c['ranges'], LocaleRules::parseAcceptLanguage($c['header']), $c['name']);
        }
        foreach ($v['resolve'] as $c) {
            self::assertSame(self::expected($c, 'result'), self::outcome(fn () => LocaleRules::resolve($c['explicit'], $c['preference'], $c['accept_language'],
                $c['default'], $c['supported'])), $c['name']);
        }
        foreach ($v['fallback'] as $c) {
            self::assertSame($c['chain'], LocaleRules::fallbackChain($c['locale'], $c['silo_default'], $c['application_default']), $c['name']);
        }
    }

    public function testKeysFilesMessagesAndCatalogues(): void
    {
        $v = self::v();
        foreach ($v['keys'] as $c) {
            self::assertSame($c['valid'] ? $c['key'] : 'ERROR:VALIDATION_FAILED', self::outcome(fn () => LocaleRules::messageKey($c['namespace'], $c['key'])), $c['name']);
        }
        foreach ($v['files'] as $c) {
            self::assertSame(self::expected($c, 'file'), self::outcome(fn () => LocaleRules::catalogueFileName($c['namespace'], $c['locale'])), $c['file'] ?? $c['locale']);
        }
        foreach ($v['messages'] as $c) {
            $expected = self::expected($c, 'arguments');
            if (\is_array($expected)) {
                ksort($expected);
            }
            $actual = self::outcome(fn () => LocaleRules::messageArguments($c['message']));
            if (\is_array($actual)) {
                ksort($actual);
            }
            self::assertSame($expected, $actual, $c['name']);
        }
        foreach ($v['catalogues'] as $c) {
            self::assertSame(self::expected($c, 'missing'), self::outcome(fn () => LocaleRules::checkCatalogues($c['namespace'], $c['default_locale'], $c['catalogues'])), $c['name']);
        }
        foreach ($v['lookups'] as $c) {
            self::assertSame(self::expected($c, 'result'), self::outcome(fn () => LocaleRules::lookup($c['key'], $c['chain'], $c['catalogues'])), $c['name']);
        }
        foreach ($v['render'] as $c) {
            if (($c['error'] ?? null) === 'UNSUPPORTED_BY_REFERENCE') {
                // Typed, plural and select arguments are ICU's: renderSimple refuses them; module-localization renders them.
                self::assertStringStartsWith('ERROR:', (string) self::outcome(fn () => LocaleRules::renderSimple($c['message'], $c['params'])), $c['name']);
                continue;
            }
            self::assertSame(self::expected($c, 'text'), self::outcome(fn () => LocaleRules::renderSimple($c['message'], $c['params'])), $c['name']);
        }
    }

    public function testFormattingFromTheVectorsCldrData(): void
    {
        $cldr = self::v()['cldr'];
        self::assertSame('41', (string) $cldr['version']);
        foreach ($cldr['integers'] as $c) {
            self::assertSame($c['text'], LocaleFormat::integer($c['value'], $cldr['locales'][$c['locale']]), "{$c['locale']} {$c['value']}");
        }
        foreach ($cldr['money'] as $c) {
            self::assertSame($c['text'], LocaleFormat::money($c['amount'], $c['currency'], $cldr['locales'][$c['locale']]), "{$c['locale']} {$c['amount']} {$c['currency']}");
        }
        foreach ($cldr['dates'] as $c) {
            self::assertSame($c['text'], LocaleFormat::dateTime($c['at'], $c['time_zone'], $c['style'], $cldr['locales'][$c['locale']]),
                "{$c['locale']} {$c['at']} {$c['time_zone']} {$c['style']}");
        }
        // Not in the vectors (no case falls on noon or midnight): CLDR `h` is 1–12, so both show 12.
        self::assertSame('12:00 PM', LocaleFormat::dateTime('2026-12-05T10:00:00Z', 'Africa/Johannesburg', 'time_short', $cldr['locales']['en']), 'noon');
        self::assertSame('12:00 AM', LocaleFormat::dateTime('2026-12-05T22:00:00Z', 'Africa/Johannesburg', 'time_short', $cldr['locales']['en']), 'midnight');
    }
}
