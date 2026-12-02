<?php

declare(strict_types=1);

namespace App\Http;

use App\Booking\Exceptions\BookingException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** Errors as RFC 9457 problem details, for every route under /api. */
final class ProblemDetails
{
    public static function render(Throwable $e, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*')) {
            return null;
        }

        return match (true) {
            $e instanceof BookingException => self::problem($e->status(), $e->type(), $e->getMessage(), $e->extensions()),
            $e instanceof ValidationException => self::problem(422, 'validation-error', 'The request is invalid.', ['errors' => $e->errors()]),
            $e instanceof AuthenticationException => self::problem(401, 'unauthenticated', 'Send a valid bearer token.'),
            $e instanceof ModelNotFoundException => self::problem(404, 'not-found', 'Not found.'),
            $e instanceof HttpExceptionInterface => self::problem(
                $e->getStatusCode(),
                match ($e->getStatusCode()) {
                    404 => 'not-found',
                    405 => 'method-not-allowed',
                    429 => 'too-many-requests',
                    default => 'http-'.$e->getStatusCode(),
                },
                $e->getMessage() ?: 'Not found.',
                [],
                $e->getHeaders(),
            ),
            default => null, // unexpected errors keep Laravel's handling (logged, generic 500)
        };
    }

    /**
     * @param  array<string, mixed>  $extensions
     * @param  array<array-key, mixed>  $headers
     */
    private static function problem(int $status, string $type, string $detail, array $extensions = [], array $headers = []): JsonResponse
    {
        return new JsonResponse(
            ['type' => "/problems/{$type}", 'title' => str_replace('-', ' ', ucfirst($type)), 'status' => $status, 'detail' => $detail] + $extensions,
            $status,
            ['Content-Type' => 'application/problem+json'] + $headers,
        );
    }
}
