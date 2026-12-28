<?php

use App\Enums\ChargeStatus;
use App\Ledger\SystemAccounts;
use App\Models\Charge;
use App\Models\ChargeTransition;
use App\Models\LedgerTransaction;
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
    DB::statement('TRUNCATE TABLE tenants, personal_access_tokens, charge_transitions, charges, idempotency_keys, ledger_entries, ledger_transactions, accounts RESTART IDENTITY CASCADE');
});

function startTransitionRequest(string $chargeId, string $verb): Process
{
    $code = sprintf(
        "\$r = app(Illuminate\\Contracts\\Http\\Kernel::class)->handle(Illuminate\\Http\\Request::create('/charges/%s/%s', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer sk_concurrency_test'], '{}')); echo 'RESULT|'.\$r->getStatusCode();",
        $chargeId,
        $verb,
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

function resultStatus(Process $process): int
{
    $process->wait();
    $output = $process->getOutput().$process->getErrorOutput();

    expect(preg_match('/RESULT\|(\d+)/', $output, $m))->toBe(1, $output);

    return (int) $m[1];
}

it('captures a charge exactly once when many captures race', function () {
    $charge = Charge::factory()->create(['status' => ChargeStatus::Authorized, 'amount' => 9_900, 'currency' => 'BRL']);

    $statuses = array_map(resultStatus(...), array_map(
        fn () => startTransitionRequest($charge->id, 'capture'),
        range(1, 10),
    ));

    expect(array_count_values($statuses))->toEqual([200 => 1, 409 => 9])
        ->and($charge->fresh()?->status)->toBe(ChargeStatus::Captured)
        ->and(LedgerTransaction::count())->toBe(1)
        ->and(ChargeTransition::count())->toBe(1)
        ->and(app(SystemAccounts::class)->pspReceivable('BRL')->balance)->toBe(9_900);
});

it('lets only one of capture and fail win on the same authorized charge', function () {
    $charge = Charge::factory()->create(['status' => ChargeStatus::Authorized, 'amount' => 500, 'currency' => 'BRL']);

    $processes = [];
    for ($i = 0; $i < 5; $i++) {
        $processes[] = startTransitionRequest($charge->id, 'capture');
        $processes[] = startTransitionRequest($charge->id, 'fail');
    }
    $statuses = array_map(resultStatus(...), $processes);

    expect(array_count_values($statuses))->toEqual([200 => 1, 409 => 9])
        ->and(ChargeTransition::count())->toBe(1);

    // Consistência: se capturou, há 1 lançamento; se falhou, nenhum.
    $final = $charge->fresh()?->status;
    expect(LedgerTransaction::count())->toBe($final === ChargeStatus::Captured ? 1 : 0);
});
