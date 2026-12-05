<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Localization;

use SiloKit\Contracts\Context\SiloContext;

/**
 * Text by key (D50; rules localization.catalogue, message, fallback, isolate). Catalogues ship in the
 * release and are never edited at run time. A key missing in the requested locale falls back along
 * locale → language → the Silo default → the application default; each fallback is counted, never with the
 * placeholder values. Argument values are wrapped in directional isolates.
 */
interface Translator
{
    /**
     * Values by argument name: strings for simple and select arguments, integers for number and plural
     * arguments (never floats), ZonedTime for date and time arguments.
     *
     * @param array<string, string|int|ZonedTime> $params
     * @throws \SiloKit\Contracts\Error\ContractViolation VALIDATION_FAILED for an unknown key or a missing or mistyped value
     */
    public function text(SiloContext $context, string $key, array $params, string $locale): string;
}
