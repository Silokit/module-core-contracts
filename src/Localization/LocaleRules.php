<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Localization;

use SiloKit\Contracts\Error\ContractViolation;

/**
 * Rules localization.tag, supported, resolve, direction, key, catalogue, message, completeness, fallback and
 * isolate (D50), as pure functions, conformance-tested against `conformance/vectors/localization.json`.
 * Formatting from CLDR data is LocaleFormat; rendering ICU's typed, plural and select arguments is
 * module-localization's.
 */
final class LocaleRules
{
    public const RTL_SCRIPTS = ['Adlm', 'Arab', 'Hebr', 'Mand', 'Nkoo', 'Rohg', 'Samr', 'Syrc', 'Thaa'];
    public const RTL_LANGUAGES = ['ar', 'ckb', 'dv', 'fa', 'he', 'ks', 'lrc', 'mzn', 'ps', 'sd', 'syr', 'ug', 'ur', 'yi'];
    public const PLURAL_KEYWORDS = ['zero', 'one', 'two', 'few', 'many', 'other'];
    public const NUMBER_STYLES = ['integer', 'percent'];
    public const DATE_STYLES = ['short', 'medium', 'long', 'full'];
    public const SOURCES = ['explicit', 'preference', 'negotiated', 'default'];
    public const MAX_SUPPORTED = 50;
    /** U+2068 FIRST STRONG ISOLATE and U+2069 POP DIRECTIONAL ISOLATE (rule localization.isolate). */
    public const FSI = "\u{2068}";
    public const PDI = "\u{2069}";
    private const TAG = '/^([A-Za-z]{2,3})(?:-([A-Za-z]{4}))?(?:-([A-Za-z]{2}|[0-9]{3}))?$/D';
    private const NAMESPACE = '/^(silokit\.[a-z0-9_]+|[a-z0-9_]+)$/D';
    private const MESSAGE_KEY = '/^[a-z0-9_]+(\.[a-z0-9_]+)+$/D';
    private const Q = '/^q=(0(\.[0-9]{0,3})?|1(\.0{0,3})?)$/D';

    private function __construct()
    {
    }

    /** Rule localization.tag: `language[-Script][-REGION]` in canonical case; anything else is refused. */
    public static function canonical(mixed $tag): string
    {
        if (!\is_string($tag) || preg_match(self::TAG, $tag, $m) !== 1) {
            throw ContractViolation::validation('A locale is language[-Script][-REGION].');
        }
        $script = $m[2] ?? '';
        $region = $m[3] ?? '';

        return strtolower($m[1]) . ($script !== '' ? '-' . ucfirst(strtolower($script)) : '') . ($region !== '' ? '-' . strtoupper($region) : '');
    }

    /** The tag without its region: zu-ZA → zu, sr-Latn-RS → sr-Latn. */
    public static function base(string $tag): string
    {
        return implode('-', array_filter(explode('-', $tag), static fn (string $p): bool => !ctype_upper($p) && !ctype_digit($p)));
    }

    /**
     * Rule localization.supported: 1–50 canonical locales, no repeats, the default among them.
     *
     * @param list<string> $supported
     * @return list<string>
     */
    public static function checkSupported(mixed $default, mixed $supported): array
    {
        if (!\is_array($supported) || !array_is_list($supported) || $supported === [] || \count($supported) > self::MAX_SUPPORTED
            || \count(array_unique($supported, SORT_REGULAR)) !== \count($supported)) {
            throw ContractViolation::validation('Supported locales are 1–50 distinct locales.');
        }
        foreach ([...$supported, $default] as $tag) {
            if (self::canonical($tag) !== $tag) {
                throw ContractViolation::validation('Supported locales are stored canonical.');
            }
        }
        if (!\in_array($default, $supported, true)) {
            throw ContractViolation::validation('The default locale is one of the supported locales.');
        }

        return $supported;
    }

    /**
     * Language ranges in order of preference; malformed ranges, `*` and q=0 are skipped; a header over 1,000
     * characters is ignored.
     *
     * @return list<string>
     */
    public static function parseAcceptLanguage(?string $header): array
    {
        if ($header === null || \strlen($header) > 1000) {
            return [];
        }
        $ranges = [];
        foreach (explode(',', $header) as $position => $item) {
            $parts = array_map('trim', explode(';', $item));
            if (\count($parts) > 2 || $parts[0] === '' || $parts[0] === '*') {
                continue;
            }
            $weight = 1000; // thousandths: a q-value has at most three decimals
            if (\count($parts) === 2) {
                if (preg_match(self::Q, $parts[1]) !== 1) {
                    continue;
                }
                [$whole, $fraction] = explode('.', substr($parts[1], 2) . '.');
                $weight = (int) $whole * 1000 + (int) str_pad($fraction, 3, '0');
            }
            try {
                $tag = self::canonical($parts[0]);
            } catch (ContractViolation) {
                continue;
            }
            if ($weight > 0) {
                $ranges[] = [$weight, $position, $tag];
            }
        }
        usort($ranges, static fn (array $a, array $b): int => [$b[0], $a[1]] <=> [$a[0], $b[1]]);

        return array_column($ranges, 2);
    }

    /**
     * The exact tag; else the same language (and script) with a region, first in the supported list; else the
     * bare language.
     *
     * @param list<string> $supported
     */
    public static function negotiate(string $tag, array $supported): ?string
    {
        if (\in_array($tag, $supported, true)) {
            return $tag;
        }
        $base = self::base($tag);
        foreach ($supported as $candidate) {
            if ($candidate !== $base && self::base($candidate) === $base) {
                return $candidate;
            }
        }

        return \in_array($base, $supported, true) ? $base : null;
    }

    /** Rule localization.direction: `ltr` or `rtl`. */
    public static function direction(string $tag): string
    {
        $parts = explode('-', self::canonical($tag));
        $script = null;
        foreach (\array_slice($parts, 1) as $p) {
            if (\strlen($p) === 4) {
                $script = $p;
                break;
            }
        }

        return ($script !== null ? \in_array($script, self::RTL_SCRIPTS, true) : \in_array($parts[0], self::RTL_LANGUAGES, true)) ? 'rtl' : 'ltr';
    }

    /**
     * Rule localization.resolve: an explicit choice, the PERSON's preference, Accept-Language, the Silo default.
     * Never country, IP address or currency.
     *
     * @param list<string> $supported
     * @return array{locale: string, source: string, direction: string} contracts localization/resolution
     */
    public static function resolve(?string $explicit, ?string $preference, ?string $acceptLanguage, string $default, array $supported): array
    {
        self::checkSupported($default, $supported);
        $result = static fn (string $locale, string $source): array => ['locale' => $locale, 'source' => $source, 'direction' => self::direction($locale)];
        foreach (['explicit' => $explicit, 'preference' => $preference] as $source => $candidate) {
            if ($candidate === null) {
                continue;
            }
            try {
                $tag = self::canonical($candidate);
            } catch (ContractViolation) {
                continue;
            }
            if (\in_array($tag, $supported, true)) {
                return $result($tag, $source);
            }
        }
        foreach (self::parseAcceptLanguage($acceptLanguage) as $tag) {
            if (($found = self::negotiate($tag, $supported)) !== null) {
                return $result($found, 'negotiated');
            }
        }

        return $result($default, 'default');
    }

    /**
     * Rule localization.fallback: the locale, without its region, the Silo default, the application default;
     * repeats dropped.
     *
     * @return list<string>
     */
    public static function fallbackChain(string $locale, string $siloDefault, string $applicationDefault): array
    {
        return array_values(array_unique([$locale, self::base($locale), $siloDefault, $applicationDefault]));
    }

    /** Rule localization.key. */
    public static function messageKey(string $namespace, string $key): string
    {
        if (preg_match(self::NAMESPACE, $namespace) !== 1 || $namespace === 'silokit' || \strlen($namespace) > 64) {
            throw ContractViolation::validation("'{$namespace}' is not a catalogue namespace.");
        }
        if (\strlen($key) > 200 || preg_match(self::MESSAGE_KEY, $key) !== 1 || !str_starts_with($key, $namespace . '.')) {
            throw ContractViolation::validation("'{$key}' is not a message key of namespace {$namespace}.");
        }

        return $key;
    }

    /** Rule localization.catalogue: `<namespace>.<locale>.json`. */
    public static function catalogueFileName(string $namespace, string $locale): string
    {
        self::messageKey($namespace, $namespace . '.x');
        if (self::canonical($locale) !== $locale) {
            throw ContractViolation::validation('A catalogue is named by its canonical locale.');
        }

        return "{$namespace}.{$locale}.json";
    }

    /**
     * Rule localization.message: the argument names and kinds a message uses; refuses anything outside the
     * allowed ICU subset (markup, entities, skeletons, numbered arguments).
     *
     * @return array<string, string> name => simple|number|date|time|plural|selectordinal|select
     */
    public static function messageArguments(mixed $text): array
    {
        if (!\is_string($text) || !mb_check_encoding($text, 'UTF-8') || mb_strlen($text) < 1 || mb_strlen($text) > 2000) {
            throw ContractViolation::validation('A message is 1–2,000 characters.');
        }
        $parser = new MessageParser($text);
        $parser->text(0, false, false);

        return $parser->args;
    }

    /**
     * Rule localization.completeness, for one namespace: the default-locale catalogue is the complete set;
     * another locale uses only its keys, each with the same argument names. Returns the keys each other
     * locale lacks (they fall back at run time).
     *
     * @param array<string, array<string, string>> $catalogues locale => key => message
     * @return array<string, list<string>>
     */
    public static function checkCatalogues(string $namespace, string $defaultLocale, array $catalogues): array
    {
        if (!isset($catalogues[$defaultLocale])) {
            throw ContractViolation::validation("The {$defaultLocale} catalogue of {$namespace} is missing.");
        }
        $arguments = [];
        foreach ($catalogues as $locale => $messages) {
            $locale = (string) $locale;
            if (self::canonical($locale) !== $locale) {
                throw ContractViolation::validation("Catalogue locale {$locale} is not canonical.");
            }
            foreach ($messages as $key => $message) {
                $names = array_keys(self::messageArguments($message));
                sort($names);
                $arguments[$locale][self::messageKey($namespace, (string) $key)] = $names;
            }
            $arguments[$locale] ??= [];
        }
        $default = $arguments[$defaultLocale];
        $missing = [];
        foreach ($arguments as $locale => $args) {
            if ($locale === $defaultLocale) {
                continue;
            }
            foreach ($args as $key => $names) {
                if (!\array_key_exists($key, $default)) {
                    throw ContractViolation::validation("{$locale} has {$key}, which the {$defaultLocale} catalogue lacks.");
                }
                if ($names !== $default[$key]) {
                    throw ContractViolation::validation("{$locale} {$key} uses other arguments than {$defaultLocale}.");
                }
            }
            $lacks = array_keys(array_diff_key($default, $args));
            sort($lacks, SORT_STRING);
            $missing[$locale] = $lacks;
        }

        return $missing;
    }

    /**
     * Rule localization.fallback: the first catalogue along the chain that has the key.
     *
     * @param list<string> $chain
     * @param array<string, array<string, string>> $catalogues
     * @return array{locale: string, message: string}
     */
    public static function lookup(string $key, array $chain, array $catalogues): array
    {
        foreach ($chain as $locale) {
            if (isset($catalogues[$locale][$key])) {
                return ['locale' => $locale, 'message' => $catalogues[$locale][$key]];
            }
        }

        throw ContractViolation::validation("No catalogue along the chain has {$key}.");
    }

    /**
     * Renders a message whose arguments are all simple, each value wrapped in directional isolates (rule
     * localization.isolate). Typed, plural and select arguments need ICU (module-localization).
     *
     * @param array<string, string|int> $params
     */
    public static function renderSimple(string $text, array $params): string
    {
        self::messageArguments($text);
        $out = [];
        (new MessageParser($text))->text(0, false, false, $out);
        $rendered = '';
        foreach ($out as $part) {
            if (\is_array($part)) {
                if (!\array_key_exists($part[1], $params)) {
                    throw ContractViolation::validation("No value for {{$part[1]}}.");
                }
                $rendered .= self::FSI . $params[$part[1]] . self::PDI;
            } else {
                $rendered .= $part;
            }
        }

        return $rendered;
    }
}
