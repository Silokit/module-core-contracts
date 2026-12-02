<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Readiness;

use SiloKit\Contracts\Deployment\Environment;
use SiloKit\Contracts\Error\ContractViolation;

/** contracts `readiness/check-definition`: what a module registers. */
final class CheckDefinition
{
    public const KEY_PATTERN = '^[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*$';
    public const MODULE_PATTERN = '^(module-[a-z][a-z0-9-]*|core)$';

    /** @param list<Environment> $environments */
    public function __construct(
        public readonly string $checkKey,
        public readonly string $providerModule,
        public readonly string $title,
        public readonly bool $blocking,
        public readonly array $environments,
        public readonly ?string $v12Item = null,
    ) {
        self::key($checkKey);
        self::module($providerModule);
        if ($title === '' || mb_strlen($title) > 120 || ($v12Item !== null && mb_strlen($v12Item) > 60)) {
            throw ContractViolation::validation('Check title is 1–120 characters; v12 item at most 60.');
        }
        if ($environments === [] || \count(array_unique(array_map(static fn (Environment $e): string => $e->value, $environments))) !== \count($environments)) {
            throw ContractViolation::validation('A check applies to at least one environment, each once.');
        }
    }

    public function appliesTo(Environment $environment): bool
    {
        return \in_array($environment, $this->environments, true);
    }

    public static function key(string $key): string
    {
        if (\strlen($key) > 80 || preg_match('/' . self::KEY_PATTERN . '/D', $key) !== 1) {
            throw ContractViolation::validation('Readiness check key must be <area>.<check>.');
        }

        return $key;
    }

    public static function module(string $module): string
    {
        if (preg_match('/' . self::MODULE_PATTERN . '/D', $module) !== 1) {
            throw ContractViolation::validation('Provider must be "core" or a module-* name.');
        }

        return $module;
    }

    /** @param array<string, mixed> $c */
    public static function fromContract(array $c): self
    {
        return new self((string) $c['check_key'], (string) $c['provider_module'], (string) $c['title'], (bool) $c['blocking'],
            array_map(static fn (string $e): Environment => Environment::from($e), $c['environments']), $c['v12_item'] ?? null);
    }

    /** @return array<string, mixed> */
    public function toContract(): array
    {
        return ['check_key' => $this->checkKey, 'provider_module' => $this->providerModule, 'title' => $this->title, 'blocking' => $this->blocking,
            'environments' => array_map(static fn (Environment $e): string => $e->value, $this->environments), 'v12_item' => $this->v12Item];
    }
}
