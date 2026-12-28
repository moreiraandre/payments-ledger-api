<?php

return [
    // API somente com token: sem autenticação por cookie/sessão (SPA).
    'stateful' => [],
    'guard' => [],

    // Os tokens não expiram sozinhos; são revogados com `api-key:revoke`.
    'expiration' => null,

    // Facilita que scanners de segredos reconheçam uma chave vazada.
    'token_prefix' => env('SANCTUM_TOKEN_PREFIX', 'sk_'),
];
