<?php

use App\Models\Charge;
use App\Models\IdempotencyKey;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

// Processos separados enxergam apenas dados commitados: por isso truncate, e não transação.
uses(DatabaseTruncation::class);

beforeEach(function () {
    // Os processos filhos se autenticam com esta chave.
    TestCase::tenant()->tokens()->create(['name' => 'test', 'token' => hash('sha256', 'sk_concurrency_test'), 'abilities' => ['*']]);
});

afterEach(function () {
    DB::statement('TRUNCATE TABLE tenants, personal_access_tokens, idempotency_keys, charges RESTART IDENTITY CASCADE');
});

/**
 * Dispara um processo PHP real que faz POST /charges passando pelo kernel HTTP da aplicação.
 */
function startChargeRequest(string $key, int $amount): Process
{
    $code = sprintf(
        "\$r = app(Illuminate\\Contracts\\Http\\Kernel::class)->handle(Illuminate\\Http\\Request::create('/charges', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer sk_concurrency_test', 'HTTP_IDEMPOTENCY_KEY' => '%s'], '{\"amount\":%d,\"currency\":\"BRL\"}')); echo 'RESULT|'.\$r->getStatusCode().'|'.(\$r->headers->get('Idempotent-Replayed') ?? 'no').'|'.\$r->getContent();",
        $key,
        $amount,
    );

    $process = new Process(
        [PHP_BINARY, 'artisan', 'tinker', '--no-interaction', '--execute='.$code],
        base_path(),
        ['APP_ENV' => 'testing', 'DB_DATABASE' => 'testing', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync'],
    );
    $process->setTimeout(120);
    $process->start();

    return $process;
}

/**
 * @return array{status: int, replayed: bool, id: string}
 */
function parseResult(Process $process): array
{
    $process->wait();
    $output = $process->getOutput().$process->getErrorOutput();

    expect(preg_match('/RESULT\|(\d+)\|(\w+)\|(.*)/s', $output, $m))->toBe(1, $output);

    $body = json_decode(trim($m[3]), true);

    return [
        'status' => (int) $m[1],
        'replayed' => $m[2] === 'true',
        'id' => is_array($body) && is_array($body['data'] ?? null) ? (string) $body['data']['id'] : '',
    ];
}

it('creates a single charge when many requests with the same key arrive at once', function () {
    $processes = [];
    for ($i = 0; $i < 12; $i++) {
        $processes[] = startChargeRequest('same-key', 4200);
    }

    $results = array_map(parseResult(...), $processes);

    expect(Charge::count())->toBe(1)
        ->and(IdempotencyKey::count())->toBe(1)
        ->and(collect($results)->pluck('status')->unique()->all())->toBe([201])
        ->and(collect($results)->pluck('id')->unique()->count())->toBe(1)
        ->and(collect($results)->where('replayed', false))->toHaveCount(1)
        ->and(collect($results)->where('replayed', true))->toHaveCount(11);
});

it('keeps different keys independent under concurrency', function () {
    $processes = [];
    for ($i = 0; $i < 6; $i++) {
        $processes[] = startChargeRequest("key-{$i}", 100 + $i);
        $processes[] = startChargeRequest("key-{$i}", 100 + $i);
    }

    $results = array_map(parseResult(...), $processes);

    expect(Charge::count())->toBe(6)
        ->and(collect($results)->pluck('id')->unique()->count())->toBe(6)
        ->and(collect($results)->pluck('status')->unique()->all())->toBe([201]);
});
