<?php

use App\Events\DomainEventPublished;
use App\Models\OutboxEvent;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Outbox\OutboxPublisher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use OpenTelemetry\SDK\Sdk;
use Tests\TestCase;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::fake();
    $this->withApiKey();
});

it('keeps the correlation id sent by the client and generates one otherwise', function () {
    $this->getJson('/charges', ['X-Correlation-ID' => 'order-42'])->assertHeader('X-Correlation-ID', 'order-42');

    expect(Str::isUuid($this->getJson('/charges')->headers->get('X-Correlation-ID')))->toBeTrue();
});

it('replaces unsafe correlation ids', function (string $unsafe) {
    $header = $this->getJson('/charges', ['X-Correlation-ID' => $unsafe])->headers->get('X-Correlation-ID');

    expect($header)->not->toBe($unsafe)->and(Str::isUuid($header))->toBeTrue();
})->with(['with spaces' => 'a b', 'too long' => str_repeat('a', 129), 'quotes' => '"x"']);

it('returns a correlation id on errors too', function () {
    $this->withToken('sk_unknown')->getJson('/charges', ['X-Correlation-ID' => 'abc'])
        ->assertUnauthorized()
        ->assertHeader('X-Correlation-ID', 'abc');
});

it('carries the id from the request to the event, the delivery and the webhook', function () {
    $this->postJson('/webhook-endpoints', ['url' => 'http://client.test/hooks'])->assertCreated();
    $this->postJson('/charges', ['amount' => 100, 'currency' => 'BRL'], ['X-Correlation-ID' => 'trace-me'])->assertCreated();

    expect(OutboxEvent::query()->sole()->correlation_id)->toBe('trace-me')
        ->and(WebhookDelivery::query()->sole()->correlation_id)->toBe('trace-me');
    Http::assertSent(fn (Request $request) => $request->hasHeader('X-Correlation-ID', 'trace-me'));
});

it('restores the id when the sweeper publishes outside the request', function () {
    Queue::fake(); // o caminho rápido se perde; sobra o varredor
    $this->postJson('/charges', ['amount' => 100, 'currency' => 'BRL'], ['X-Correlation-ID' => 'swept'])->assertCreated();
    Context::flush();

    $seen = null;
    Event::listen(DomainEventPublished::class, function () use (&$seen) {
        $seen = Context::get('correlation_id');
    });
    app(OutboxPublisher::class)->publishPending(10);

    expect($seen)->toBe('swept')->and(Context::get('correlation_id'))->toBeNull();
});

it('keeps the original id when a delivery is resent by another request', function () {
    WebhookEndpoint::query()->create([
        'tenant_id' => TestCase::tenant()->id, 'url' => 'http://client.test/hooks',
        'secret' => 'whsec_test', 'events' => ['*'], 'active' => true,
    ]);
    $this->postJson('/charges', ['amount' => 100, 'currency' => 'BRL'], ['X-Correlation-ID' => 'first'])->assertCreated();

    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $log) use (&$logged) {
        if ($log->message === 'webhook delivery attempt') {
            $logged[] = Context::get('correlation_id');
        }
    });
    $id = WebhookDelivery::query()->sole()->id;
    $this->postJson("/webhook-deliveries/{$id}/resend", [], ['X-Correlation-ID' => 'second'])->assertAccepted();

    expect($logged)->toBe(['first']);
    expect(Http::recorded()->last()[0]->header('X-Correlation-ID'))->toBe(['first']);
});

it('runs the tests with telemetry disabled', function () {
    expect(Sdk::isDisabled())->toBeTrue();
});
