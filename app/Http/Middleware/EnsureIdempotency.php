<?php

namespace App\Http\Middleware;

use App\Enums\IdempotencyStatus;
use App\Http\Exceptions\DiscardIdempotencyKey;
use App\Http\Responses\ErrorResponse;
use App\Models\ApiKey;
use App\Models\IdempotencyKey;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Idempotência por `Idempotency-Key`.
 *
 * - A chave vale por API key: clientes diferentes podem usar o mesmo valor sem se enxergar.
 * - Mesma chave + mesmo corpo: devolve a resposta original (header `Idempotent-Replayed: true`)
 *   sem reprocessar.
 * - Mesma chave + corpo diferente: 422 `idempotency_key_reused`.
 * - Concorrência: a chave é reservada (INSERT ... ON CONFLICT DO NOTHING) na MESMA transação
 *   de banco da requisição. Uma segunda requisição com a mesma chave espera o commit da
 *   primeira e então recebe o replay, então o efeito acontece uma única vez.
 * - Respostas 5xx revertem a transação, liberando a chave para nova tentativa.
 * - A chave expira (config `idempotency.ttl_hours`); depois disso é tratada como nova.
 */
class EnsureIdempotency
{
    public const HEADER = 'Idempotency-Key';

    private const array STORED_HEADERS = ['Content-Type', 'Location'];

    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header(self::HEADER);

        if ($key === null) {
            return $next($request);
        }

        if (trim($key) === '' || strlen($key) > 255) {
            return ErrorResponse::make(
                'invalid_idempotency_key',
                'The Idempotency-Key header must be a non-empty string of at most 255 characters.',
                422,
            );
        }

        /** @var ApiKey $apiKey */
        $apiKey = $request->attributes->get(AuthenticateApiKey::ATTRIBUTE);
        $scope = $apiKey->id.' '.$request->method().' /'.$request->path();
        $hash = $this->fingerprint($request);

        try {
            return DB::transaction(fn (): Response => $this->process($request, $next, $key, $scope, $hash));
        } catch (DiscardIdempotencyKey $e) {
            return $e->response;
        }
    }

    private function process(Request $request, Closure $next, string $key, string $scope, string $hash): Response
    {
        $owner = $this->claim($key, $scope, $hash);

        if ($owner instanceof Response) {
            return $owner;
        }

        /** @var Response $response */
        $response = $next($request);

        if ($response->getStatusCode() >= 500) {
            throw new DiscardIdempotencyKey($response);
        }

        $headers = [];
        foreach (self::STORED_HEADERS as $name) {
            $value = $response->headers->get($name);
            if ($value !== null) {
                $headers[$name] = $value;
            }
        }

        $owner->update([
            'status' => IdempotencyStatus::Completed,
            'response_status' => $response->getStatusCode(),
            'response_headers' => $headers,
            'response_body' => (string) $response->getContent(),
        ]);

        return $response;
    }

    /**
     * Reserva a chave. Devolve o registro (somos o dono e devemos executar) ou uma resposta
     * pronta (replay, conflito).
     */
    private function claim(string $key, string $scope, string $hash): IdempotencyKey|Response
    {
        $attributes = [
            'key' => $key,
            'scope' => $scope,
            'request_hash' => $hash,
            'status' => IdempotencyStatus::Processing,
            'expires_at' => now()->addHours(config()->integer('idempotency.ttl_hours')),
            'created_at' => now(),
        ];

        // Bloqueia até a transação concorrente (se houver) terminar.
        $inserted = IdempotencyKey::query()->insertOrIgnore([$attributes]);

        $record = IdempotencyKey::query()
            ->where('key', $key)
            ->where('scope', $scope)
            ->lockForUpdate()
            ->firstOrFail();

        if ($inserted > 0) {
            return $record;
        }

        if ($record->expires_at->isPast()) {
            // Chave expirada: recomeça com o novo corpo.
            $record->forceFill($attributes + [
                'response_status' => null,
                'response_headers' => null,
                'response_body' => null,
            ])->save();

            return $record;
        }

        if (! hash_equals($record->request_hash, $hash)) {
            return ErrorResponse::make(
                'idempotency_key_reused',
                'This Idempotency-Key was already used with a different request.',
                422,
            );
        }

        if ($record->status !== IdempotencyStatus::Completed) {
            return ErrorResponse::make(
                'idempotency_request_in_progress',
                'A request with this Idempotency-Key is still being processed.',
                409,
                [],
                ['Retry-After' => '1'],
            );
        }

        return response((string) $record->response_body, $record->response_status ?? 200, $record->response_headers ?? [])
            ->header('Idempotent-Replayed', 'true');
    }

    /** Hash estável: a ordem das chaves do JSON e da query string não importa. */
    private function fingerprint(Request $request): string
    {
        $content = $request->getContent();
        $decoded = json_decode($content, true);
        $body = is_array($decoded) ? $this->canonicalize($decoded) : $content;

        $query = $this->canonicalize($request->query());

        return hash('sha256', json_encode([$request->method(), $request->path(), $query, $body], JSON_THROW_ON_ERROR));
    }

    /**
     * @param  array<array-key, mixed>  $value
     * @return array<array-key, mixed>
     */
    private function canonicalize(array $value): array
    {
        foreach ($value as $k => $item) {
            if (is_array($item)) {
                $value[$k] = $this->canonicalize($item);
            }
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }
}
