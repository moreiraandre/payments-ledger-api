<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;

/**
 * Formato único de erro da API:
 * {"error": {"code": "...", "message": "...", "details": {...}}}
 */
final class ErrorResponse
{
    /**
     * @param  array<array-key, mixed>  $details
     * @param  array<string, string>  $headers
     */
    public static function make(string $code, string $message, int $status, array $details = [], array $headers = []): JsonResponse
    {
        $error = ['code' => $code, 'message' => $message];

        if ($details !== []) {
            $error['details'] = $details;
        }

        return response()->json(['error' => $error], $status, $headers);
    }
}
