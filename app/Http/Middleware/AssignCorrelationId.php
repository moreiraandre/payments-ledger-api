<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Keepsuit\LaravelOpenTelemetry\Facades\Tracer;
use Symfony\Component\HttpFoundation\Response;

/**
 * Dá a cada requisição um correlation id: aceita o `X-Correlation-ID` do cliente ou gera um.
 * Guardado no `Context` do Laravel, ele sai em todos os logs e segue para os jobs despachados.
 */
class AssignCorrelationId
{
    public const HEADER = 'X-Correlation-ID';

    public const KEY = 'correlation_id';

    public function handle(Request $request, Closure $next): Response
    {
        $startedAt = hrtime(true);
        $received = (string) $request->header(self::HEADER);
        // Valor do cliente vai para logs e headers de saída: só caracteres inofensivos.
        $id = preg_match('/^[A-Za-z0-9._:-]{1,128}$/D', $received) === 1 ? $received : (string) Str::uuid7();

        Context::add(self::KEY, $id);
        Tracer::activeSpan()->setAttribute(self::KEY, $id);

        /** @var Response $response */
        $response = $next($request);
        $response->headers->set(self::HEADER, $id);

        $tenant = $request->user('sanctum');

        Log::info('request handled', [
            'method' => $request->method(),
            'path' => '/'.ltrim($request->path(), '/'),
            'status' => $response->getStatusCode(),
            'duration_ms' => (int) ((hrtime(true) - $startedAt) / 1_000_000),
            'tenant_id' => $tenant instanceof Tenant ? $tenant->id : null,
        ]);

        return $response;
    }
}
