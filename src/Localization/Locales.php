<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Localization;

use SiloKit\Contracts\Context\SiloContext;

/**
 * Which locales a Silo supports and which one a request reads (D50; rules localization.supported, resolve,
 * direction). module-localization implements it, with the supported locales as module-configuration
 * settings `localization.default_locale` and `localization.supported_locales`, overridable per Silo.
 *
 * A resolution belongs to the request, not to the Silo context: it grants nothing and Policy never reads it.
 */
interface Locales
{
    /** @return array{default_locale: string, supported_locales: list<string>} contracts localization/supported-locales */
    public function supported(SiloContext $context): array;

    public function default(SiloContext $context): string;

    /**
     * An explicit choice (switcher, `?lang=`, cookie), the PERSON's preference, `Accept-Language`, the Silo
     * default; candidates the Silo does not support are skipped. Never country, IP address or currency.
     *
     * @return array{locale: string, source: string, direction: string} contracts localization/resolution
     */
    public function resolve(SiloContext $context, ?string $explicit, ?string $preference, ?string $acceptLanguage): array;

    /** @throws \SiloKit\Contracts\Error\ContractViolation VALIDATION_FAILED for anything but language[-Script][-REGION] */
    public function canonical(string $tag): string;

    /** `ltr` or `rtl`. */
    public function direction(string $tag): string;
}
