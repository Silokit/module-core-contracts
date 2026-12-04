<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Module;

use SiloKit\Contracts\Error\ContractViolation;

/**
 * One Admin page a module (or Core) offers (v12 §17; D30). The Admin itself is a client in
 * module-frontend; it renders the pages the installed modules declare, so it never needs to know
 * modules in advance.
 *
 * A page is shown, and opened, only when the Silo's Policy allows `action` on `resourceType` for the
 * viewer. That only decides what is visible: every action taken on the page goes through Core's API,
 * Policy and Audit again.
 */
final class AdminPage
{
    public const ID_PATTERN = '^[a-z][a-z0-9-]*\.[a-z][a-z0-9-]*$';
    public const ROUTE_PATTERN = '^/[a-z0-9]+(-[a-z0-9]+)*(/[a-z0-9]+(-[a-z0-9]+)*)*$';
    /** Navigation sections, in display order. */
    public const SECTIONS = ['overview', 'commerce', 'money', 'people', 'operations', 'platform', 'security'];

    /**
     * @param string $id "<module>.<page>", e.g. "domain.domains"; "core.<page>" is reserved for Core
     * @param string $route path under the Admin, e.g. "/domains"
     * @param string $action Policy action that must be allowed to see the page, e.g. "READ"
     * @param string $resourceType Policy resource type, e.g. "domain"
     * @param ?string $icon a Tabler icon name, e.g. "world"
     */
    public function __construct(
        public readonly string $id,
        public readonly string $title,
        public readonly string $route,
        public readonly string $section,
        public readonly string $action,
        public readonly string $resourceType,
        public readonly int $order = 100,
        public readonly ?string $icon = null,
    ) {
        if (preg_match('/' . self::ID_PATTERN . '/D', $id) !== 1 || \strlen($id) > 80) {
            throw ContractViolation::validation('An Admin page id is "<module>.<page>".');
        }
        if (trim($title) === '' || mb_strlen($title) > 60) {
            throw ContractViolation::validation('An Admin page title is 1–60 characters.');
        }
        if (\strlen($route) > 100 || preg_match('#' . self::ROUTE_PATTERN . '#D', $route) !== 1) {
            throw ContractViolation::validation('An Admin route is a lower-case path such as "/domains" or "/orders/disputes".');
        }
        if (!\in_array($section, self::SECTIONS, true)) {
            throw ContractViolation::validation('Unknown Admin section "' . $section . '".');
        }
        if (preg_match('/^[A-Z][A-Z0-9_]{1,63}$/D', $action) !== 1 || preg_match('/^[a-z][a-z0-9_]{1,63}$/D', $resourceType) !== 1) {
            throw ContractViolation::validation('An Admin page names the Policy action and resource type it requires.');
        }
        if ($order < 0 || $order > 1000 || ($icon !== null && preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/D', $icon) !== 1)) {
            throw ContractViolation::validation('Order is 0–1000; an icon is a Tabler icon name.');
        }
    }

    /** The module that owns the page ("core" for Core's own). */
    public function module(): string
    {
        return explode('.', $this->id, 2)[0];
    }
}
