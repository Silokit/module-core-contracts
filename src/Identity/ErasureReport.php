<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Identity;

/** What one eraser did (contracts identity/erasure-report): counts per kind of record, never personal data. */
final class ErasureReport
{
    private const KIND = '/^[a-z][a-z0-9_]{0,63}$/D';

    /** @var array<string, array{erased: int, de_identified: int, retained: int}> */
    private array $records = [];

    public function __construct(public readonly string $eraser)
    {
        if (preg_match('/^(module:[a-z][a-z0-9-]{0,63}|app:[a-z][a-z0-9_]{0,31})$/D', $eraser) !== 1) {
            throw new \InvalidArgumentException('An eraser is module:<name> or app:<application id>.');
        }
    }

    public function erased(string $kind, int $n): self
    {
        return $this->add($kind, 'erased', $n);
    }

    public function deIdentified(string $kind, int $n): self
    {
        return $this->add($kind, 'de_identified', $n);
    }

    public function retained(string $kind, int $n): self
    {
        return $this->add($kind, 'retained', $n);
    }

    /** @return array<string, mixed> contracts identity/erasure-report */
    public function toContract(ErasureSubject $subject): array
    {
        $records = [];
        foreach ($this->records as $kind => $r) {
            $records[] = ['kind' => $kind] + $r;
        }

        return ['person_id' => $subject->personId->value, 'tombstone_id' => $subject->tombstoneId->value, 'eraser' => $this->eraser,
            'scope' => $subject->scope, 'records' => $records];
    }

    private function add(string $kind, string $what, int $n): self
    {
        if (preg_match(self::KIND, $kind) !== 1 || $n < 0) {
            throw new \InvalidArgumentException('A record kind is snake_case; counts are not negative.');
        }
        $this->records[$kind] ??= ['erased' => 0, 'de_identified' => 0, 'retained' => 0];
        $this->records[$kind][$what] += $n;

        return $this;
    }
}
