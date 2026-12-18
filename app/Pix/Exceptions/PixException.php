<?php

namespace App\Pix\Exceptions;

use App\Http\Responses\ErrorResponse;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/** Erro de regra do Pix, já com o código e o status HTTP do formato de erro padrão da API. */
class PixException extends RuntimeException
{
    /**
     * @param  array<array-key, mixed>  $details
     */
    public function __construct(public readonly string $errorCode, string $message, public readonly int $status, public readonly array $details = [])
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return ErrorResponse::make($this->errorCode, $this->getMessage(), $this->status, $this->details);
    }
}
