<?php

use App\Charges\ChargeStateMachine;
use App\Enums\ChargeStatus;
use App\Enums\OutboxStatus;
use App\Events\DomainEventPublished;
use App\Jobs\PublishOutboxEvent;
use App\Models\Charge;
use App\Models\LedgerTransaction;
use App\Models\OutboxEvent;
use App\Outbox\EventPublisher;
use App\Outbox\OutboxPublisher;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->withApiKey());

function transition(Charge $charge, ChargeStatus $to): void
{
    app(ChargeStateMachine::class)->transition($charge, $to);
}

function authorizedCharge(int $amount = 1_000): Charge
{
    return Charge::factory()->create(['status' => ChargeStatus::Authorized, 'amount' => $amount, 'currency' => 'BRL']);
}

/** Troca o publisher por um que conta chamadas (e opcionalmente falha). */
function countingPublisher(?Closure $failWhen = null): object
{
    $publisher = new class implements EventPublisher
    {
        /** @var list<string> */
        public array $published = [];

        public ?Closure $failWhen = null;

        public function publish(OutboxEvent $event): void
        {
            if ($this->failWhen !== null && ($this->failWhen)($event)) {
                throw new RuntimeException('broker unavailable');
            }
            $this->published[] = $event->id;
        }
    };
    $publisher->failWhen = $failWhen;
    app()->instance(EventPublisher::class, $publisher);

    return $publisher;
}

it('records charge.created in the outbox when a charge is created', function () {
    Queue::fake();

    $id = $this->postJson('/charges', ['amount' => 100, 'currency' => 'BRL'])->assertCreated()->json('data.id');

    $event = OutboxEvent::sole();
    expect($event->type)->toBe('charge.created')
        ->and($event->aggregate_type)->toBe('charge')
        ->and($event->aggregate_id)->toBe($id)
        ->and($event->status)->toBe(OutboxStatus::Pending)
        ->and($event->payload['charge']['amount'])->toBe(100)
        ->and($event->payload['transition'])->toMatchArray(['from' => null, 'to' => 'pending']);
});

it('records one event per transition in the same transaction', function () {
    Queue::fake();
    $charge = authorizedCharge(2_500);

    transition($charge, ChargeStatus::Captured);

    $event = OutboxEvent::sole();
    expect($event->type)->toBe('charge.captured')
        ->and($event->payload['transition']['ledger_transaction_id'])->toBe(LedgerTransaction::sole()->id)
        ->and($event->payload['charge']['status'])->toBe('captured');
});

it('does not record an event for a rejected transition', function () {
    Queue::fake();

    expect(fn () => transition(Charge::factory()->create(['status' => 'pending']), ChargeStatus::Captured))->toThrow(Exception::class);

    expect(OutboxEvent::count())->toBe(0);
    Queue::assertNothingPushed();
});

it('drops the event and the job when the transaction rolls back', function () {
    Queue::fake();
    $charge = authorizedCharge();
    // O lançamento no ledger falha (referência duplicada): a transição inteira é desfeita.
    LedgerTransaction::factory()->create(['reference' => "charge:{$charge->id}:captured"]);

    expect(fn () => transition($charge, ChargeStatus::Captured))->toThrow(QueryException::class);

    expect(OutboxEvent::count())->toBe(0);
    Queue::assertNothingPushed();
});

it('dispatches the fast-path job only after the commit', function () {
    Queue::fake();

    transition(authorizedCharge(), ChargeStatus::Captured);

    Queue::assertPushedOn('outbox', PublishOutboxEvent::class, fn (PublishOutboxEvent $job) => $job->eventId === OutboxEvent::sole()->id);
});

it('publishes right after commit when the queue runs the job', function () {
    $received = [];
    Event::listen(DomainEventPublished::class, function (DomainEventPublished $e) use (&$received) {
        $received[] = $e;
    });

    transition(authorizedCharge(), ChargeStatus::Captured); // fila `sync` nos testes

    $event = OutboxEvent::sole();
    expect($event->status)->toBe(OutboxStatus::Published)
        ->and($event->published_at)->not->toBeNull()
        ->and($received)->toHaveCount(1)
        ->and($received[0]->eventId)->toBe($event->id)
        ->and($received[0]->type)->toBe('charge.captured');
});

it('loses no event when the app dies after the commit: the sweeper publishes it', function () {
    // O job nunca roda (a aplicação caiu depois do commit).
    Queue::fake();
    $received = [];
    Event::listen(DomainEventPublished::class, function (DomainEventPublished $e) use (&$received) {
        $received[] = $e->eventId;
    });

    transition(authorizedCharge(), ChargeStatus::Captured);
    $event = OutboxEvent::sole();
    expect($event->status)->toBe(OutboxStatus::Pending);

    $this->artisan('outbox:publish')->expectsOutputToContain('Published 1 outbox event(s).')->assertSuccessful();

    expect($event->fresh()?->status)->toBe(OutboxStatus::Published)->and($received)->toBe([$event->id]);
});

it('publishes each event only once even if triggered repeatedly', function () {
    Queue::fake();
    $publisher = countingPublisher();
    transition(authorizedCharge(), ChargeStatus::Captured);
    $id = OutboxEvent::sole()->id;

    $service = app(OutboxPublisher::class);

    expect($service->publishById($id))->toBeTrue()
        ->and($service->publishById($id))->toBeFalse()
        ->and($service->publishPending(10))->toBe(0);

    $this->artisan('outbox:publish')->expectsOutputToContain('Published 0')->assertSuccessful();

    expect($publisher->published)->toBe([$id]);
});

it('publishes pending events oldest first and in batches', function () {
    Queue::fake();
    $publisher = countingPublisher();
    foreach (range(1, 7) as $_) {
        transition(authorizedCharge(), ChargeStatus::Captured);
    }
    $expected = OutboxEvent::orderBy('id')->pluck('id')->all();

    $this->artisan('outbox:publish', ['--limit' => 3])->expectsOutputToContain('Published 7')->assertSuccessful();

    expect($publisher->published)->toBe($expected)
        ->and(OutboxEvent::where('status', OutboxStatus::Published)->count())->toBe(7);
});

it('keeps the event pending, records the error and retries later when publishing fails', function () {
    Queue::fake();
    $state = new stdClass;
    $state->broken = true;
    $publisher = countingPublisher(fn () => $state->broken);
    transition(authorizedCharge(), ChargeStatus::Captured);

    $this->artisan('outbox:publish')->expectsOutputToContain('Published 0')->assertSuccessful();

    $event = OutboxEvent::sole();
    expect($event->status)->toBe(OutboxStatus::Pending)
        ->and($event->attempts)->toBe(1)
        ->and($event->last_error)->toBe('broker unavailable');

    $state->broken = false;
    $this->artisan('outbox:publish')->expectsOutputToContain('Published 1')->assertSuccessful();

    expect($event->fresh()?->status)->toBe(OutboxStatus::Published)->and($publisher->published)->toBe([$event->id]);
});

it('marks the event as failed after the maximum number of attempts', function () {
    Queue::fake();
    config(['outbox.max_attempts' => 3]);
    countingPublisher(fn () => true);
    transition(authorizedCharge(), ChargeStatus::Captured);

    foreach (range(1, 5) as $_) {
        $this->artisan('outbox:publish')->assertSuccessful();
    }

    $event = OutboxEvent::sole();
    expect($event->status)->toBe(OutboxStatus::Failed)->and($event->attempts)->toBe(3);
});

it('is scheduled every minute and horizon watches the outbox queue first', function () {
    $this->artisan('schedule:list')->expectsOutputToContain('outbox:publish')->assertSuccessful();

    expect(config('horizon.defaults.supervisor-1.queue'))->toBe(['outbox', 'webhooks', 'default'])
        ->and(config('outbox.queue'))->toBe('outbox');
});
