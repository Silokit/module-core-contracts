<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Error;

/**
 * Base exception. Every failure that can cross an API boundary carries a contract ErrorCode.
 * Messages are for operators; never put secrets or personal data in them.
 */
class SiloKitException extends \RuntimeException
{
    public function __construct(
        public readonly ErrorCode $errorCode,
        string $message = '',
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message !== '' ? $message : $errorCode->value, 0, $previous);
    }
}
