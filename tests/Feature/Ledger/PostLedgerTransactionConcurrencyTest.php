<?php

use App\Ledger\NewEntry;
use App\Ledger\PostLedgerTransaction;
use App\Models\Account;
use App\Models\LedgerEntry;
use App\Models\LedgerTransaction;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

// Processos separados enxergam apenas dados commitados: por isso truncate, e não transação.
uses(DatabaseTruncation::class);

// Os dados ficam commitados: limpa para não vazar para os outros testes.
afterEach(function () {
    DB::statement('TRUNCATE TABLE ledger_entries, ledger_transactions, accounts RESTART IDENTITY CASCADE');
});

/**
 * Dispara um processo PHP real que lança uma transferência A -> B de 1 centavo.
 */
function startTransfer(string $from, string $to): Process
{
    $code = sprintf(
        "app(%s::class)->handle('concurrent', [%s::debit('%s', 1), %s::credit('%s', 1)]);",
        PostLedgerTransaction::class,
        NewEntry::class,
        $from,
        NewEntry::class,
        $to,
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

it('stays consistent when many processes post to the same accounts at once', function () {
    $a = Account::factory()->create();
    $b = Account::factory()->create();

    $total = 24;

    // Metade A -> B, metade B -> A: ordens de lock opostas, que causariam deadlock sem ordenação.
    $processes = [];
    for ($i = 0; $i < $total; $i++) {
        $processes[] = $i % 2 === 0 ? startTransfer($a->id, $b->id) : startTransfer($b->id, $a->id);
    }

    foreach ($processes as $process) {
        $process->wait();
        expect($process->getExitCode())->toBe(0, $process->getOutput().$process->getErrorOutput());
    }

    expect(LedgerTransaction::count())->toBe($total)
        ->and(LedgerEntry::count())->toBe($total * 2);

    foreach ([$a, $b] as $account) {
        $account->refresh();
        expect($account->balance)->toBe($account->computedBalance());
    }

    expect($a->balance + $b->balance)->toBe(0)
        ->and($a->balance)->toBe(0); // 12 débitos e 12 créditos de 1 centavo
});

it('does not lose updates when many processes debit the same account', function () {
    $source = Account::factory()->create();
    $target = Account::factory()->create();

    $total = 30;

    $processes = [];
    for ($i = 0; $i < $total; $i++) {
        $processes[] = startTransfer($source->id, $target->id);
    }

    foreach ($processes as $process) {
        $process->wait();
        expect($process->getExitCode())->toBe(0, $process->getOutput().$process->getErrorOutput());
    }

    $source->refresh();
    $target->refresh();

    expect($source->balance)->toBe($total)
        ->and($target->balance)->toBe(-$total)
        ->and($source->computedBalance())->toBe($total)
        ->and($target->computedBalance())->toBe(-$total);
});
