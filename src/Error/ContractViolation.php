<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Error;

/** A value or operation breaks a contract rule (shape, invariant, or lifecycle). */
final class ContractViolation extends SiloKitException
{
    public static function validation(string $message): self
    {
        return new self(ErrorCode::ValidationFailed, $message);
    }
}
