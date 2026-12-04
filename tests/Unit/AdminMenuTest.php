<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SiloKit\Contracts\Error\ContractViolation;
use SiloKit\Contracts\Module\AdminMenu;
use SiloKit\Contracts\Module\AdminPage;
use SiloKit\Contracts\Module\Extension;
use SiloKit\Contracts\Module\ProvidesAdminPages;

final class AdminMenuTest extends TestCase
{
    /** @param list<AdminPage> $pages */
    private static function module(string $name, array $pages): Extension
    {
        return new class ($name, $pages) implements Extension, ProvidesAdminPages {
            public static string $n = '';

            public function __construct(string $name, private readonly array $pages)
            {
                self::$n = $name;
            }

            public static function name(): string
            {
                return self::$n;
            }

            public function adminPages(): array
            {
                return $this->pages;
            }
        };
    }

    private static function refused(callable $fn): string
    {
        try {
            $fn();
        } catch (ContractViolation $e) {
            return $e->getMessage();
        }
        self::fail('accepted');
    }

    public function testTheMenuIsBuiltFromWhatIsInstalledInDisplayOrder(): void
    {
        $menu = AdminMenu::build([
            'ecommerce' => self::module('ecommerce', [new AdminPage('ecommerce.orders', 'Orders', '/orders', 'commerce', 'READ', 'order', 10, 'shopping-cart'),
                new AdminPage('ecommerce.wallets', 'Wallets', '/wallets', 'money', 'READ', 'wallet')]),
            'domain' => self::module('domain', [new AdminPage('domain.domains', 'Domains', '/domains', 'platform', 'READ', 'domain', 10, 'world')]),
            'security' => new class () implements Extension {
                public static function name(): string
                {
                    return 'security';
                }
            },
        ], [new AdminPage('core.dashboard', 'Dashboard', '/dashboard', 'overview', 'READ', 'silo', 0, 'layout-dashboard'),
            new AdminPage('core.changes', 'Changes awaiting approval', '/changes', 'operations', 'APPROVE', 'change')]);

        self::assertSame(['core.dashboard', 'ecommerce.orders', 'ecommerce.wallets', 'core.changes', 'domain.domains'], array_map(static fn (AdminPage $p): string => $p->id, $menu->pages()));
        self::assertSame(['overview', 'commerce', 'money', 'operations', 'platform'], array_keys($menu->sections()));
        self::assertSame('APPROVE', $menu->page('core.changes')?->action);
        self::assertNull($menu->page('gigs.gigs'), 'a module that is not installed has no pages');
    }

    public function testModulesDeclareOnlyTheirOwnPagesAndNothingCollides(): void
    {
        $orders = new AdminPage('ecommerce.orders', 'Orders', '/orders', 'commerce', 'READ', 'order');
        self::assertStringContainsString('only its own pages', self::refused(fn () => AdminMenu::build(['domain' => self::module('domain', [$orders])])));
        self::assertStringContainsString('only its own pages', self::refused(fn () => AdminMenu::build(['evil' => self::module('evil',
            [new AdminPage('core.changes', 'Changes', '/x', 'operations', 'READ', 'change')])])), 'core pages are Core\'s');
        self::assertStringContainsString('under "core."', self::refused(fn () => AdminMenu::build([], [$orders])));
        self::assertStringContainsString('route /orders', self::refused(fn () => AdminMenu::build(['ecommerce' => self::module('ecommerce', [$orders])],
            [new AdminPage('core.orders', 'Orders', '/orders', 'commerce', 'READ', 'order')])));
        self::assertStringContainsString('id ecommerce.orders', self::refused(fn () => AdminMenu::build(['ecommerce' => self::module('ecommerce',
            [$orders, new AdminPage('ecommerce.orders', 'Orders again', '/orders-2', 'commerce', 'READ', 'order')])])));
    }

    public function testPagesAreValidated(): void
    {
        foreach ([['Domains', 'Domains', '/domains', 'platform', 'READ', 'domain'], ['domain.domains', '', '/domains', 'platform', 'READ', 'domain'],
            ['domain.domains', 'Domains', 'domains', 'platform', 'READ', 'domain'], ['domain.domains', 'Domains', '/../secrets', 'platform', 'READ', 'domain'],
            ['domain.domains', 'Domains', '/Domains', 'platform', 'READ', 'domain'], ['domain.domains', 'Domains', '/domains', 'misc', 'READ', 'domain'],
            ['domain.domains', 'Domains', '/domains', 'platform', 'read', 'domain'], ['domain.domains', 'Domains', '/domains', 'platform', 'READ', 'Domain'],
            ['domain.domains', 'Domains', 'https://evil.example/', 'platform', 'READ', 'domain']] as $i => $args) {
            self::refused(fn () => new AdminPage(...$args));
            self::addToAssertionCount(1);
        }
        self::refused(fn () => new AdminPage('domain.domains', 'Domains', '/domains', 'platform', 'READ', 'domain', 1001));
        self::refused(fn () => new AdminPage('domain.domains', 'Domains', '/domains', 'platform', 'READ', 'domain', 1, '<svg>'));
        self::assertSame('domain', (new AdminPage('domain.domains', 'Domains', '/domains', 'platform', 'READ', 'domain'))->module());
    }
}
