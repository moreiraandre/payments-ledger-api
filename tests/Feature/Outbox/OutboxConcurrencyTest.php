<?php

use App\Enums\OutboxStatus;
use App\Models\OutboxEvent;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Process\Process;
use Tests\TestCase;

// Processos separados enxergam apenas dados commitados: por isso truncate, e não transação.
uses(DatabaseTruncation::class);

afterEach(function () {
    Schema::dropIfExists('publish_probe');
    DB::statement('TRUNCATE TABLE outbox_events RESTART IDENTITY CASCADE');
});

/**
 * Processo PHP real que roda o varredor com um publisher que registra cada publicação
 * (sem constraint, para detectar duplicatas).
 */
function startSweeper(): Process
{
    $code = "app()->bind(App\\Outbox\\EventPublisher::class, fn () => new class implements App\\Outbox\\EventPublisher { public function publish(App\\Models\\OutboxEvent \$event): void { Illuminate\\Support\\Facades\\DB::table('publish_probe')->insert(['event_id' => \$event->id]); usleep(10000); } }); Illuminate\\Support\\Facades\\Artisan::call('outbox:publish', ['--limit' => 4]); echo 'DONE';";

    $process = new Process(
        [PHP_BINARY, 'artisan', 'tinker', '--no-interaction', '--execute='.$code],
        base_path(),
        ['APP_ENV' => 'testing', 'DB_DATABASE' => 'testing', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync'],
    );
    $process->setTimeout(120);
    $process->start();

    return $process;
}

it('publishes every event exactly once when several workers sweep at the same time', function () {
    Schema::create('publish_probe', function ($table) {
        $table->id();
        $table->string('event_id');
    });

    $total = 24;
    foreach (range(1, $total) as $i) {
        OutboxEvent::create([
            'tenant_id' => TestCase::tenant()->id,
            'type' => 'charge.captured',
            'aggregate_type' => 'charge',
            'aggregate_id' => "agg-{$i}",
            'payload' => ['n' => $i],
            'status' => OutboxStatus::Pending,
            'created_at' => now(),
        ]);
    }

    $processes = array_map(fn () => startSweeper(), range(1, 5));
    foreach ($processes as $process) {
        $process->wait();
        expect($process->getOutput())->toContain('DONE', $process->getErrorOutput());
    }

    $probe = DB::table('publish_probe')->pluck('event_id');

    expect($probe)->toHaveCount($total)
        ->and($probe->unique())->toHaveCount($total)
        ->and(OutboxEvent::where('status', OutboxStatus::Published)->count())->toBe($total)
        ->and(OutboxEvent::where('status', OutboxStatus::Pending)->count())->toBe(0);
});
