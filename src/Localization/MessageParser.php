<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Localization;

use SiloKit\Contracts\Error\ContractViolation;

/**
 * The ICU MessageFormat subset SiloKit allows (rule localization.message): simple, number, date and time
 * arguments; plural, selectordinal and select with an `other` case; apostrophe quoting. No markup, no HTML
 * entities, no skeletons, no numbered arguments. Offsets are bytes; every syntax character is ASCII, so
 * multibyte text passes through untouched. Internal to LocaleRules.
 *
 * @internal
 */
final class MessageParser
{
    /** @var array<string, string> */
    public array $args = [];

    public function __construct(private readonly string $s)
    {
    }

    /**
     * Parses text up to the end (or the `}` that closes a nested case when $nested). When $out is given,
     * appends literal text (strings) and simple arguments (['arg', name]); other arguments are refused there.
     *
     * @param list<string|array{0: string, 1: string}>|null $out
     */
    public function text(int $i, bool $nested, bool $plural, ?array &$out = null): int
    {
        $s = $this->s;
        $n = \strlen($s);
        while ($i < $n) {
            $c = $s[$i];
            if ($c === "'") {
                $next = substr($s, $i + 1, 1);
                if ($next === "'") {
                    $out !== null && $out[] = "'";
                    $i += 2;
                } elseif ($next === '{' || $next === '}' || ($plural && $next === '#')) {
                    $j = strpos($s, "'", $i + 1);
                    if ($j === false) {
                        $this->fail();
                    }
                    $out !== null && $out[] = substr($s, $i + 1, $j - $i - 1);
                    $i = $j + 1;
                } else {
                    $out !== null && $out[] = $c;
                    ++$i;
                }
            } elseif ($c === '{') {
                $i = $this->argument($i + 1, $out);
            } elseif ($c === '}') {
                if (!$nested) {
                    $this->fail();
                }

                return $i;
            } elseif ($c === '<' && preg_match('/\G<[A-Za-z\/!?]/', $s, $m, 0, $i) === 1) {
                $this->fail();
            } elseif ($c === '&' && preg_match('/\G&(#[0-9]+|#x[0-9A-Fa-f]+|[A-Za-z][A-Za-z0-9]*);/', $s, $m, 0, $i) === 1) {
                $this->fail();
            } else {
                $out !== null && $out[] = $c;
                ++$i;
            }
        }
        if ($nested) {
            $this->fail();
        }

        return $i;
    }

    /** @param list<string|array{0: string, 1: string}>|null $out */
    private function argument(int $i, ?array &$out): int
    {
        [$name, $i] = $this->word($this->ws($i), '[a-z][a-z0-9_]*');
        $i = $this->ws($i);
        $s = $this->s;
        if (substr($s, $i, 1) === '}') {
            $this->record($name, 'simple');
            $out !== null && $out[] = ['arg', $name];

            return $i + 1;
        }
        if (substr($s, $i, 1) !== ',') {
            $this->fail();
        }
        if ($out !== null) {
            throw ContractViolation::validation('Only simple arguments render without ICU.');
        }
        [$kind, $i] = $this->word($this->ws($i + 1), '[a-z]+');
        $i = $this->ws($i);
        if (\in_array($kind, ['number', 'date', 'time'], true)) {
            $this->record($name, $kind);
            if (substr($s, $i, 1) === ',') {
                [$style, $i] = $this->word($this->ws($i + 1), '[a-z]+');
                if (!\in_array($style, $kind === 'number' ? LocaleRules::NUMBER_STYLES : LocaleRules::DATE_STYLES, true)) {
                    $this->fail();
                }
                $i = $this->ws($i);
            }
            if (substr($s, $i, 1) !== '}') {
                $this->fail();
            }

            return $i + 1;
        }
        if (!\in_array($kind, ['plural', 'selectordinal', 'select'], true) || substr($s, $i, 1) !== ',') {
            $this->fail();
        }
        $this->record($name, $kind);
        $i = $this->ws($i + 1);
        $plural = $kind !== 'select';
        if ($plural && substr($s, $i, 7) === 'offset:') {
            [, $i] = $this->word($i + 7, '[0-9]+');
        }
        $cases = [];
        while (true) {
            $i = $this->ws($i);
            if (substr($s, $i, 1) === '}') {
                break;
            }
            if ($plural) {
                [$case, $i] = $this->word($i, '=[0-9]+|[a-z]+');
                if (!str_starts_with($case, '=') && !\in_array($case, LocaleRules::PLURAL_KEYWORDS, true)) {
                    $this->fail();
                }
            } else {
                [$case, $i] = $this->word($i, '[a-z0-9_]+');
            }
            if (isset($cases[$case])) {
                $this->fail();
            }
            $cases[$case] = true;
            $i = $this->ws($i);
            if (substr($s, $i, 1) !== '{') {
                $this->fail();
            }
            $i = $this->text($i + 1, true, $plural) + 1;
        }
        if (!isset($cases['other'])) {
            $this->fail();
        }

        return $i + 1;
    }

    private function record(string $name, string $kind): void
    {
        $this->args[$name] ??= $kind;
        if ($this->args[$name] !== $kind || \count($this->args) > 20) {
            $this->fail();
        }
    }

    /** @return array{0: string, 1: int} */
    private function word(int $i, string $pattern): array
    {
        if (preg_match('/\G(?:' . $pattern . ')/', $this->s, $m, 0, $i) !== 1) {
            $this->fail();
        }

        return [$m[0], $i + \strlen($m[0])];
    }

    private function ws(int $i): int
    {
        return preg_match('/\G\s+/u', $this->s, $m, 0, $i) === 1 ? $i + \strlen($m[0]) : $i;
    }

    private function fail(): never
    {
        throw ContractViolation::validation('The message is outside the ICU MessageFormat subset SiloKit allows.');
    }
}
