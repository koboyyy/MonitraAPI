<?php

use App\Exceptions\ApiValidationException;
use App\Exceptions\AuthenticationFailedException;
use App\Exceptions\ConflictException;
use App\Exceptions\LaporanException;
use App\Http\Middleware\ApiCors;
use App\Http\Middleware\ApiSecurityHeaders;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureTokenAbility;
use App\Http\Middleware\ForceJson;
use App\Http\Middleware\IdempotencyMiddleware;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        apiPrefix: 'api/v1',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append([
            ForceJson::class,
            ApiSecurityHeaders::class,
            ApiCors::class,
        ]);
        $middleware->redirectGuestsTo(fn (Request $request): ?string => null);
        $middleware->alias([
            'role' => EnsureRole::class,
            'token' => EnsureTokenAbility::class,
            'password.changed' => EnsurePasswordChanged::class,
            'idempotent' => IdempotencyMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, Throwable $exception): bool => $request->is('api/*')
                || $request->is('healthz')
                || $request->expectsJson(),
        );

        $exceptions->render(function (Throwable $exception, Request $request): ?JsonResponse {
            if (! $request->is('api/*') && ! $request->is('healthz')) {
                return null;
            }

            $status = match (true) {
                $exception instanceof LaporanException => $exception->status,
                $exception instanceof ApiValidationException => 422,
                $exception instanceof ValidationException => 422,
                $exception instanceof AuthenticationFailedException,
                $exception instanceof AuthenticationException => 401,
                $exception instanceof AuthorizationException => 403,
                $exception instanceof ConflictException => 409,
                $exception instanceof ModelNotFoundException => 404,
                $exception instanceof ThrottleRequestsException => 429,
                $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
                default => 500,
            };

            $code = match (true) {
                $exception instanceof LaporanException => $exception->errorCode,
                $exception instanceof ApiValidationException => $exception->errorCode(),
                $status === 400 => 'BAD_REQUEST',
                $status === 401 => 'UNAUTHENTICATED',
                $status === 403 => 'FORBIDDEN',
                $status === 404 => 'NOT_FOUND',
                $status === 409 => (
                    $exception instanceof ConflictException
                        ? ($exception->errorCode() ?? 'CONFLICT')
                        : 'CONFLICT'
                ),
                $status === 422 => 'VALIDATION_ERROR',
                $status === 429 => 'RATE_LIMITED',
                default => 'INTERNAL_ERROR',
            };

            $message = match (true) {
                $exception instanceof LaporanException,
                $exception instanceof AuthenticationFailedException,
                $exception instanceof ConflictException,
                $exception instanceof ApiValidationException,
                $exception instanceof AuthorizationException => $exception->getMessage(),
                $status === 400 => __('api.errors.bad_request'),
                $status === 401 => __('api.errors.unauthenticated'),
                $status === 403 => __('api.errors.forbidden'),
                $status === 404 => __('api.errors.not_found'),
                $status === 409 => __('api.errors.conflict'),
                $status === 422 => __('api.errors.validation'),
                $status === 429 => __('api.errors.rate_limited'),
                default => __('api.errors.internal'),
            };

            $details = [];

            if ($exception instanceof ValidationException) {
                foreach ($exception->errors() as $field => $messages) {
                    foreach ($messages as $fieldMessage) {
                        $details[] = ['field' => $field, 'message' => $fieldMessage];
                    }
                }
            }

            $response = response()->json([
                'error' => [
                    'code' => $code,
                    'message' => $message,
                    'details' => $details,
                ],
            ], $status);

            if ($exception instanceof HttpExceptionInterface) {
                $response->withHeaders($exception->getHeaders());
            }

            return $response;
        });
    })->create();
