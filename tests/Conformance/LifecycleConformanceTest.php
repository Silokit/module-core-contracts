<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Tests\Conformance;

use PHPUnit\Framework\Attributes\DataProvider;
use SiloKit\Contracts\Lifecycle\Machines;
use SiloKit\Contracts\Lifecycle\Transition;

final class LifecycleConformanceTest extends ContractsTestCase
{
    /** @return iterable<string, array{string}> */
    public static function machines(): iterable
    {
        foreach (array_keys(Machines::all()) as $name) {
            yield $name => [$name];
        }
    }

    #[DataProvider('machines')]
    public function testHandwrittenMachineEqualsContract(string $name): void
    {
        $contract = self::yaml("state-machines/{$name}.v1.yaml");
        $php = Machines::get($name);

        self::assertSame($contract['version'], $php->version, 'version');
        self::assertSame($contract['initial'], $php->initial, 'initial');
        self::assertSame($contract['states'], $php->states, 'states');
        self::assertSame($contract['terminal'], $php->terminal, 'terminal');

        $row = static fn (string $from, string $to, string $trigger, string $source, array $guards): string
            => "{$from} -> {$to} [{$trigger}] {$source} " . implode(',', $guards);
        $expected = array_map(static fn (array $t): string => $row($t['from'], $t['to'], $t['trigger'], $t['source'], $t['guards'] ?? []), $contract['transitions']);
        $actual = array_map(static fn (Transition $t): string => $row($t->from, $t->to, $t->trigger, $t->source, $t->guards), $php->transitions);
        sort($expected);
        sort($actual);
        self::assertSame($expected, $actual);
    }

    public function testEveryFoundationMachineInTheContractsIsCovered(): void
    {
        $manifest = self::yaml('compatibility/manifest.yaml')['domains'];
        $preliminary = array_keys(array_filter($manifest, static fn (array $d): bool => !$d['foundation_v1_required']));
        // Lifecycles owned by preliminary domains (domain, deployment, gigs, readiness) arrive with their gates;
        // storage's, channels' and communications' arrive early with the adoption track (D44, D46); localization has none (D50); authentication's with D52; mcp has none (D73).
        $deferred = ['domain', 'domain-connection', 'deployment', 'gig', 'gig-application', 'sensitive-change'];
        self::assertEqualsCanonicalizing(['domain', 'deployment', 'gigs', 'frontend-connection', 'readiness', 'storage', 'channels', 'communications', 'configuration', 'localization', 'authentication', 'mcp'], $preliminary);

        $inContracts = array_map(static fn (string $f): string => basename($f, '.v1.yaml'), glob(self::dir() . '/state-machines/*.v1.yaml'));
        self::assertEqualsCanonicalizing(array_values(array_diff($inContracts, $deferred)), array_keys(Machines::all()));
    }
}
