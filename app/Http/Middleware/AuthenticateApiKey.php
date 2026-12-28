<?php

namespace App\Http\Middleware;

use App\Http\Responses\ErrorResponse;
use App\Models\ApiKey;
use Closure;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exige `Authorization: Bearer <api key>` válida e não revogada.
 *
 * `AuthenticatesRequests` só posiciona o middleware na lista de prioridade do Laravel: ele roda antes
 * do rate limit e do route model binding, então quem não se autentica não descobre se um id existe.
 */
class AuthenticateApiKey implements AuthenticatesRequests
{
    public const ATTRIBUTE = 'api_key';

    public function handle(Request $request, Closure $next): Response
    {
        $plainText = $request->bearerToken();

        $apiKey = $plainText === null ? null : ApiKey::query()
            ->where('key_hash', ApiKey::hash($plainText))
            ->whereNull('revoked_at')
            ->first();

        if ($apiKey === null) {
            return ErrorResponse::make('unauthenticated', 'Missing or invalid API key.', 401, [], ['WWW-Authenticate' => 'Bearer']);
        }

        $request->attributes->set(self::ATTRIBUTE, $apiKey);

        return $next($request);
    }
}
