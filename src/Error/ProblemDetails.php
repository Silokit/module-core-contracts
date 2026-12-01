<?php

declare(strict_types=1);

namespace SiloKit\Contracts\Error;

use SiloKit\Contracts\Identifier\Id;

/**
 * Contracts `common/error`: RFC 9457 problem details, served as application/problem+json.
 * Never contains secrets, internal messages or anything about other Silos. Only a SiloKitException's
 * own code reaches the client; any other throwable becomes INTERNAL_ERROR with no detail.
 */
final class ProblemDetails
{
    public const CONTENT_TYPE = 'application/problem+json';

    /**
     * @param list<array{field: string, message: string}> $violations
     * @return array<string, mixed>
     */
    public static function for(\Throwable $error, Id $requestId, Id $correlationId, ?string $detail = null, array $violations = []): array
    {
        $code = $error instanceof SiloKitException ? $error->errorCode : ErrorCode::InternalError;
        $problem = [
            'type' => 'urn:silokit:error:' . $code->value,
            'title' => self::title($code),
            'status' => $code->httpStatus(),
            'code' => $code->value,
            'request_id' => $requestId->value,
            'correlation_id' => $correlationId->value,
            'retryable' => $code->retryable(),
        ];
        // Detail is opt-in and caller-written; exception messages are never copied in.
        if ($detail !== null && $code !== ErrorCode::InternalError) {
            $problem['detail'] = $detail;
        }
        if ($violations !== [] && $code === ErrorCode::ValidationFailed) {
            $problem['violations'] = array_values($violations);
        }

        return $problem;
    }

    private static function title(ErrorCode $code): string
    {
        return ucfirst(strtolower(str_replace('_', ' ', $code->value)));
    }
}
