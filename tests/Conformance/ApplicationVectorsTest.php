<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Tests\Conformance;

use SiloKit\Contracts\Application\ApplicationRules as A;
use SiloKit\Contracts\Error\ContractViolation;
use Symfony\Component\Yaml\Yaml;

/** ApplicationRules against contracts `conformance/vectors/application.json` (rules application.*, D53). */
final class ApplicationVectorsTest extends ContractsTestCase
{
    /** @var array<string, mixed> */
    private static array $v;

    public static function setUpBeforeClass(): void
    {
        self::$v = self::json('conformance/vectors/application.json');
    }

    private static function refused(callable $run): bool
    {
        try {
            $run();
        } catch (ContractViolation) {
            return true;
        }

        return false;
    }

    public function testIds(): void
    {
        foreach (self::$v['ids'] as $c) {
            self::assertSame(!$c['valid'], self::refused(fn () => A::checkId($c['id'])), $c['name']);
        }
    }

    public function testMigrationStatements(): void
    {
        foreach (self::$v['statements'] as $c) {
            if (isset($c['error'])) {
                self::assertTrue(self::refused(fn () => A::statementViolations($c['id'], $c['sql'])), $c['name']);
            } else {
                self::assertSame($c['violations'], A::statementViolations($c['id'], $c['sql']), $c['name']);
            }
        }
    }

    public function testTablesAfterAMigration(): void
    {
        foreach (self::$v['tables'] as $c) {
            self::assertSame($c['violations'], A::tableViolations($c['id'], $c['tables']), $c['name']);
        }
    }

    public function testEvents(): void
    {
        $catalog = array_column(Yaml::parseFile(self::dir() . '/events/catalog.yaml')['events'], 'type');
        foreach (self::$v['events'] as $c) {
            self::assertSame(!$c['valid'], self::refused(fn () => A::checkEvent($c['id'], $c['event_type'], $c['producer'], $catalog)), $c['name']);
        }
    }

    public function testAppendOnlyKeepChanges(): void
    {
        foreach (self::$v['keep_changes'] as $c) {
            self::assertSame(!$c['valid'], self::refused(fn () => A::appendOnlyKeepChange($c['old'], $c['new'])), $c['name']);
        }
    }

    public function testAppendOnlyExpiryDeletes(): void
    {
        foreach (self::$v['expiry_deletes'] as $c) {
            self::assertSame($c['allowed'], A::appendOnlyDeleteAllowed($c['marked'], $c['expiring'], $c['table'], $c['row_age'], $c['keep']), $c['name']);
        }
    }
}
