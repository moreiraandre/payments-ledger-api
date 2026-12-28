<?php

use App\Charges\Exceptions\InvalidChargeTransitionException;
use App\Http\Middleware\AssignCorrelationId;
use App\Http\Middleware\EnsureIdempotency;
use App\Http\Responses\ErrorResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: '',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(AssignCorrelationId::class);
        $middleware->alias(['idempotent' => EnsureIdempotency::class]);
        // API sem tela de login: sem isto, um 401 pedido sem `Accept: application/json` vira 500.
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // API somente JSON, com formato de erro único (ver ErrorResponse).
        $exceptions->shouldRenderJsonWhen(fn () => true);

        $exceptions->render(fn (ValidationException $e) => ErrorResponse::make(
            'validation_error', 'The given data was invalid.', 422, $e->errors(),
        ));

        $exceptions->render(fn (InvalidChargeTransitionException $e) => ErrorResponse::make(
            'invalid_transition', $e->getMessage(), 409, ['from' => $e->from->value, 'to' => $e->to->value],
        ));

        $exceptions->render(fn (ModelNotFoundException|NotFoundHttpException $e) => ErrorResponse::make(
            'not_found', 'Resource not found.', 404,
        ));

        $exceptions->render(fn (MethodNotAllowedHttpException $e) => ErrorResponse::make(
            'method_not_allowed', 'Method not allowed.', 405, [], $e->getHeaders(),
        ));

        $exceptions->render(fn (AuthenticationException $e) => ErrorResponse::make(
            'unauthenticated', 'Missing or invalid API key.', 401, [], ['WWW-Authenticate' => 'Bearer'],
        ));

        $exceptions->render(fn (ThrottleRequestsException $e) => ErrorResponse::make(
            'rate_limited', 'Too many requests.', 429, [], $e->getHeaders(),
        ));

        $exceptions->render(fn (HttpExceptionInterface $e) => ErrorResponse::make(
            'http_error', $e->getMessage() !== '' ? $e->getMessage() : 'HTTP error.', $e->getStatusCode(), [], $e->getHeaders(),
        ));

        // Em produção nunca vaza detalhes internos; com APP_DEBUG o handler padrão mostra o erro.
        $exceptions->render(function (Throwable $e) {
            if (config('app.debug')) {
                return null;
            }

            return ErrorResponse::make('server_error', 'Internal server error.', 500);
        });
    })->create();
