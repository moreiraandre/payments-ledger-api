<?php

namespace App\Http\Exceptions;

use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lançada dentro da transação do middleware de idempotência para desfazer tudo
 * (inclusive a chave) quando a requisição falha com 5xx, mantendo o retry possível.
 */
class DiscardIdempotencyKey extends RuntimeException
{
    public function __construct(public readonly Response $response)
    {
        parent::__construct('Idempotency key discarded.');
    }
}
