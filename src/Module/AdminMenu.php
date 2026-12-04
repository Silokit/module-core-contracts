<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Module;

use SiloKit\Contracts\Error\ContractViolation;

/**
 * The Admin's pages from Core and the installed modules, checked and in display order (by section,
 * then order, then title). A module declares only its own pages; "core." pages are Core's; ids and
 * routes are unique. Which pages a viewer sees is then decided per page by Policy.
 */
final class AdminMenu
{
    /** @param list<AdminPage> $pages */
    private function __construct(private readonly array $pages)
    {
    }

    /**
     * @param array<string, Extension> $extensions installed extensions by module name
     * @param list<AdminPage> $corePages Core's own pages (Live Agent, changes awaiting approval, modules…)
     */
    public static function build(array $extensions, array $corePages = []): self
    {
        $pages = [];
        foreach ($corePages as $page) {
            if (!$page instanceof AdminPage || $page->module() !== 'core') {
                throw ContractViolation::validation('Core pages are AdminPage values under "core.".');
            }
            $pages[] = $page;
        }
        foreach ($extensions as $module => $extension) {
            if (!$extension instanceof ProvidesAdminPages) {
                continue;
            }
            foreach ($extension->adminPages() as $page) {
                if (!$page instanceof AdminPage) {
                    throw ContractViolation::validation("Module '{$module}' declared something that is not an AdminPage.");
                }
                if ($page->module() !== $module) {
                    throw ContractViolation::validation("Module '{$module}' declared '{$page->id}': a module declares only its own pages.");
                }
                $pages[] = $page;
            }
        }
        foreach (['id', 'route'] as $field) {
            $values = array_map(static fn (AdminPage $p): string => $p->{$field}, $pages);
            $duplicates = array_keys(array_filter(array_count_values($values), static fn (int $n): bool => $n > 1));
            if ($duplicates !== []) {
                throw ContractViolation::validation("Two Admin pages share the {$field} " . implode(', ', $duplicates) . '.');
            }
        }
        $rank = array_flip(AdminPage::SECTIONS);
        usort($pages, static fn (AdminPage $a, AdminPage $b): int => [$rank[$a->section], $a->order, $a->title, $a->id] <=> [$rank[$b->section], $b->order, $b->title, $b->id]);

        return new self($pages);
    }

    /** @return list<AdminPage> */
    public function pages(): array
    {
        return $this->pages;
    }

    /** @return array<string, list<AdminPage>> pages by section, sections in display order, empty sections left out */
    public function sections(): array
    {
        $out = [];
        foreach ($this->pages as $page) {
            $out[$page->section][] = $page;
        }

        return $out;
    }

    public function page(string $id): ?AdminPage
    {
        foreach ($this->pages as $page) {
            if ($page->id === $id) {
                return $page;
            }
        }

        return null;
    }
}
