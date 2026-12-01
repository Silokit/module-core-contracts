<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Idempotency;

use SiloKit\Contracts\Json\CanonicalJson;

/**
 * Request hash for idempotency (contracts conventions): SHA-256 over RFC 8785 JSON of
 * {operation, path_params, body}. Webhooks don't use it; they deduplicate by provider event.
 */
final class RequestFingerprint
{
    public static function of(string $operation, array|\stdClass $pathParams, mixed $body): string
    {
        return CanonicalJson::digest([
            'operation' => $operation,
            'path_params' => $pathParams === [] ? new \stdClass() : $pathParams,
            'body' => $body,
        ]);
    }
}
