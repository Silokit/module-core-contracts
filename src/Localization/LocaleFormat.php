<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Localization;

use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Money\Currency;

/**
 * Rule localization.format, from a locale's CLDR data: integers, money from integer minor units with the
 * SiloKit currency registry's scale (never CLDR's fraction digits, never floating point), and the short date
 * and time patterns in an explicit IANA time zone. Display only: formatted text is never parsed back.
 *
 * $data is one locale's entry of the vectors' `cldr.locales` shape: decimal, group, zero, decimal_pattern,
 * currency_pattern, currency_symbols (code => symbol), date_short, time_short, am_pm [am, pm]. An
 * implementation reads it from its pinned CLDR version and states that version.
 */
final class LocaleFormat
{
    public const NBSP = "\u{00A0}";
    public const STYLES = ['date_short', 'time_short'];
    private const DIGITS = '/^(0|[1-9][0-9]{0,17})$/D';

    private function __construct()
    {
    }

    /** @param array<string, mixed> $data */
    public static function integer(string $value, array $data): string
    {
        if (preg_match(self::DIGITS, $value) !== 1) {
            throw ContractViolation::validation('An integer to format is a decimal string of at most 18 digits.');
        }
        [$prefix, $number, $suffix] = self::splitNumberPattern((string) $data['decimal_pattern']);
        $groups = array_map(static fn (string $g): string => self::digits($g, (string) $data['zero']), self::groupDigits($value, ...self::groupSizes($number)));

        return $prefix . implode((string) $data['group'], $groups) . $suffix;
    }

    /** @param array<string, mixed> $data */
    public static function money(string $amount, string $currency, array $data): string
    {
        if (preg_match(self::DIGITS, $amount) !== 1 || !isset($data['currency_symbols'][$currency])) {
            throw ContractViolation::validation('Money to format is a minor-unit amount in a known currency.');
        }
        $scale = Currency::of($currency)->scale;
        $symbol = (string) $data['currency_symbols'][$currency];
        [$prefix, $number, $suffix] = self::splitNumberPattern((string) $data['currency_pattern']);
        $digits = str_pad($amount, $scale + 1, '0', STR_PAD_LEFT);
        [$integer, $fraction] = $scale > 0 ? [substr($digits, 0, -$scale), substr($digits, -$scale)] : [$digits, ''];
        $body = implode((string) $data['group'], array_map(static fn (string $g): string => self::digits($g, (string) $data['zero']),
            self::groupDigits($integer, ...self::groupSizes($number))));
        if ($scale > 0) {
            $body .= $data['decimal'] . self::digits($fraction, (string) $data['zero']);
        }
        // CLDR currency spacing: a no-break space between the symbol and the digits unless the symbol's
        // adjacent character is itself a symbol.
        if (str_ends_with($prefix, '¤') && preg_match('/\p{S}$/u', $symbol) !== 1) {
            $prefix .= self::NBSP;
        }
        if (str_starts_with($suffix, '¤') && preg_match('/^\p{S}/u', $symbol) !== 1) {
            $suffix = self::NBSP . $suffix;
        }

        return str_replace('¤', $symbol, $prefix) . $body . str_replace('¤', $symbol, $suffix);
    }

    /**
     * The locale's short date or short time, in an explicit IANA time zone (never the server's).
     *
     * @param string $at a contracts timestamp, `YYYY-MM-DDTHH:MM:SS[.ffffff]Z`
     * @param array<string, mixed> $data
     */
    public static function dateTime(string $at, string $timeZone, string $style, array $data): string
    {
        if (!\in_array($style, self::STYLES, true)) {
            throw ContractViolation::validation('A date style is date_short or time_short.');
        }
        try {
            $zone = new \DateTimeZone($timeZone);
        } catch (\Exception) {
            throw ContractViolation::validation("Unknown time zone {$timeZone}.");
        }
        $t = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s', substr($at, 0, 19), new \DateTimeZone('UTC'));
        if ($t === false || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d{1,6})?Z$/D', $at) !== 1) {
            throw ContractViolation::validation('A timestamp is RFC 3339 in UTC.');
        }
        $t = $t->setTimezone($zone);
        [$year, $month, $day, $hour, $minute] = array_map('intval', explode(' ', $t->format('Y n j G i')));
        $zero = (string) $data['zero'];
        $out = '';
        foreach (self::dateTokens((string) $data[$style]) as [$kind, $token]) {
            if ($kind === 'literal') {
                $out .= $token;
                continue;
            }
            $n = \strlen($token);
            $out .= match ($token[0]) {
                'a' => (string) $data['am_pm'][$hour >= 12 ? 1 : 0],
                'y' => self::digits($n === 2 ? str_pad((string) ($year % 100), 2, '0', STR_PAD_LEFT) : str_pad((string) $year, $n, '0', STR_PAD_LEFT), $zero),
                'M' => self::digits(str_pad((string) $month, $n, '0', STR_PAD_LEFT), $zero),
                'd' => self::digits(str_pad((string) $day, $n, '0', STR_PAD_LEFT), $zero),
                'H' => self::digits(str_pad((string) $hour, $n, '0', STR_PAD_LEFT), $zero),
                'h' => self::digits(str_pad((string) ($hour % 12 ?: 12), $n, '0', STR_PAD_LEFT), $zero),
                'm' => self::digits(str_pad((string) $minute, $n, '0', STR_PAD_LEFT), $zero),
                default => throw ContractViolation::validation("Date pattern field {$token} is not supported."),
            };
        }

        return $out;
    }

    /** @return array{0: string, 1: string, 2: string} prefix, number pattern, suffix of the positive pattern */
    private static function splitNumberPattern(string $pattern): array
    {
        $p = mb_str_split(explode(';', $pattern)[0]);
        $positions = array_keys(array_filter($p, static fn (string $c): bool => $c === '#' || $c === '0'));
        if ($positions === []) {
            throw ContractViolation::validation('A number pattern has digits.');
        }
        $start = min($positions);
        $end = max($positions) + 1;
        while ($start > 0 && str_contains('#0,', $p[$start - 1])) {
            --$start;
        }
        if ($end < \count($p) && $p[$end] === '.') {
            ++$end;
            while ($end < \count($p) && ($p[$end] === '#' || $p[$end] === '0')) {
                ++$end;
            }
        }

        return [implode('', \array_slice($p, 0, $start)), implode('', \array_slice($p, $start, $end - $start)), implode('', \array_slice($p, $end))];
    }

    /** @return array{0: int, 1: int} primary and secondary grouping sizes */
    private static function groupSizes(string $numberPattern): array
    {
        $parts = explode(',', explode('.', $numberPattern)[0]);
        if (\count($parts) === 1) {
            return [0, 0];
        }
        $last = \strlen($parts[\count($parts) - 1]);

        return [$last, \count($parts) > 2 ? \strlen($parts[\count($parts) - 2]) : $last];
    }

    /** @return list<string> */
    private static function groupDigits(string $digits, int $primary, int $secondary): array
    {
        if ($primary === 0 || \strlen($digits) <= $primary) {
            return [$digits];
        }
        $head = substr($digits, 0, -$primary);
        $groups = [substr($digits, -$primary)];
        while (\strlen($head) > $secondary) {
            array_unshift($groups, substr($head, -$secondary));
            $head = substr($head, 0, -$secondary);
        }

        return $head !== '' ? [$head, ...$groups] : $groups;
    }

    private static function digits(string $text, string $zero): string
    {
        if ($zero === '0') {
            return $text;
        }
        $base = mb_ord($zero);

        return preg_replace_callback('/[0-9]/', static fn (array $m): string => mb_chr($base + (int) $m[0]), $text) ?? $text;
    }

    /** @return \Generator<array{0: string, 1: string}> */
    private static function dateTokens(string $pattern): \Generator
    {
        $p = mb_str_split($pattern);
        $n = \count($p);
        $i = 0;
        while ($i < $n) {
            $ch = $p[$i];
            if ($ch === "'") {
                $j = $i + 1;
                while ($j < $n && $p[$j] !== "'") {
                    ++$j;
                }
                $literal = implode('', \array_slice($p, $i + 1, $j - $i - 1));
                yield ['literal', $literal === '' ? "'" : $literal];
                $i = $j + 1;
            } elseif (preg_match('/^[A-Za-z]$/', $ch) === 1) {
                $j = $i;
                while ($j < $n && $p[$j] === $ch) {
                    ++$j;
                }
                yield ['field', implode('', \array_slice($p, $i, $j - $i))];
                $i = $j;
            } else {
                yield ['literal', $ch];
                ++$i;
            }
        }
    }
}
