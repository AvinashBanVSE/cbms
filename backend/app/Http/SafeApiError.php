<?php

declare(strict_types=1);

namespace App\Http;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** ED boundary: never forward exception messages, fields, identifiers, or internal diagnostics. */
final class SafeApiError
{
    public static function render(Throwable $error): JsonResponse
    {
        $status = match (true) {
            $error instanceof ValidationException => 422,
            $error instanceof AuthenticationException => 401,
            $error instanceof AuthorizationException, $error instanceof ModelNotFoundException => 404,
            $error instanceof HttpExceptionInterface && $error->getStatusCode() === 403 => 404,
            $error instanceof HttpExceptionInterface && in_array($error->getStatusCode(), [400, 401, 404, 405, 422, 429], true) => $error->getStatusCode(),
            default => 500,
        };
        $message = match ($status) {
            400, 422 => 'The request is invalid.',
            401 => 'Authentication is required.',
            404 => 'The requested resource is unavailable.',
            405 => 'Method not allowed.',
            429 => 'Please try again later.',
            default => 'The request could not be completed.',
        };

        return new JsonResponse(['message' => $message], $status);
    }
}
