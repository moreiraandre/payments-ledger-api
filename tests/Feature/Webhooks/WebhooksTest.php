<?php

use App\Enums\OutboxStatus;
use App\Enums\WebhookDeliveryStatus;
use App\Events\DomainEventPublished;
use App\Models\OutboxEvent;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Webhooks\WebhookSender;
use App\Webhooks\WebhookSigner;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(RefreshDatabase::class);

beforeEach(fn () => $this->withApiKey());

beforeEach(function () {
    config([
        'webhooks.require_https' => true,
        'webhooks.allow_private_hosts' => false,
        'webhooks.max_attempts' => 4,
        'webhooks.backoff_base' => 30,
        'webhooks.backoff_max' => 3600,
    ]);
});

function endpoint(array $attributes = []): WebhookEndpoint
{
    return WebhookEndpoint::query()->create([
        'tenant_id' => TestCase::tenant()->id,
        'id' => (string) Str::uuid7(),
        'url' => 'https://client.test/hooks',
        'secret' => 'whsec_test',
        'events' => ['*'],
        'active' => true,
        ...$attributes,
    ]);
}

function publishEvent(string $type = 'charge.captured'): OutboxEvent
{
    $event = OutboxEvent::query()->create([
        'tenant_id' => TestCase::tenant()->id,
        'type' => $type,
        'aggregate_type' => 'charge',
        'aggregate_id' => (string) Str::uuid7(),
        'payload' => ['charge' => ['id' => 'c1', 'amount' => 1000]],
        'status' => OutboxStatus::Published,
        'created_at' => now(),
    ]);

    event(new DomainEventPublished($event->id, $type, 'charge', $event->aggregate_id, $event->payload, $event->created_at, $event->tenant_id));

    return $event;
}

// --- API de endpoints -------------------------------------------------------

it('creates an endpoint, shows the secret once and never lists it', function () {
    $response = $this->postJson('/webhook-endpoints', ['url' => 'https://client.test/hooks', 'events' => ['charge.captured']])
        ->assertCreated()
        ->assertJsonPath('data.events', ['charge.captured'])
        ->assertJsonPath('data.active', true)
        ->assertJsonMissingPath('data.secret');

    expect($response->json('meta.secret'))->toStartWith('whsec_')->and($response->headers->get('Location'))->toContain($response->json('data.id'));

    $this->getJson('/webhook-endpoints')->assertOk()->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.secret');

    // O segredo é criptografado no banco.
    expect(WebhookEndpoint::query()->sole()->getRawOriginal('secret'))->not->toContain('whsec_');
});

it('subscribes to every event by default', function () {
    $this->postJson('/webhook-endpoints', ['url' => 'https://client.test/hooks'])->assertCreated()->assertJsonPath('data.events', ['*']);
});

it('validates endpoint input', function (array $body, string $field) {
    $this->postJson('/webhook-endpoints', $body)->assertUnprocessable()->assertJsonPath('error.code', 'validation_error')->assertJsonStructure(['error' => ['details' => [$field]]]);
})->with([
    'missing url' => [[], 'url'],
    'plain http' => [['url' => 'http://client.test/hooks'], 'url'],
    'not a url' => [['url' => 'ftp://x'], 'url'],
    'unknown event' => [['url' => 'https://client.test/h', 'events' => ['charge.exploded']], 'events.0'],
    'duplicate event' => [['url' => 'https://client.test/h', 'events' => ['charge.created', 'charge.created']], 'events.0'],
]);

it('allows plain http when https is not required', function () {
    config(['webhooks.require_https' => false]);

    $this->postJson('/webhook-endpoints', ['url' => 'http://localhost:9000/hook'])->assertCreated();
});

it('deletes an endpoint together with its history', function () {
    Http::fake();
    $endpoint = endpoint();
    publishEvent();

    $this->deleteJson("/webhook-endpoints/{$endpoint->id}")->assertNoContent();

    expect(WebhookEndpoint::count())->toBe(0)->and(WebhookDelivery::count())->toBe(0);
    $this->deleteJson("/webhook-endpoints/{$endpoint->id}")->assertNotFound();
});

// --- Entrega e assinatura -----------------------------------------------------

it('delivers a signed webhook the client can verify', function () {
    Http::fake(['client.test/*' => Http::response('ok', 200)]);
    $endpoint = endpoint();
    $event = publishEvent();

    $delivery = WebhookDelivery::sole();
    expect($delivery->status)->toBe(WebhookDeliveryStatus::Delivered)->and($delivery->attempts)->toBe(1);

    Http::assertSent(function (Request $request) use ($endpoint, $event): bool {
        $header = $request->header('Webhook-Signature')[0];
        preg_match('/^t=(\d+),v1=([0-9a-f]{64})$/', $header, $m);

        // Exatamente o que a documentação manda o cliente fazer.
        $expected = hash_hmac('sha256', $m[1].'.'.$request->body(), $endpoint->secret);

        return hash_equals($expected, $m[2])
            && $request->header('Webhook-Id')[0] === $event->id
            && $request->header('Webhook-Event')[0] === 'charge.captured'
            && $request->header('Webhook-Timestamp')[0] === $m[1]
            && $request->url() === 'https://client.test/hooks'
            && json_decode($request->body(), true)['data']['charge']['amount'] === 1000
            && json_decode($request->body(), true)['id'] === $event->id;
    });

    $attempt = $delivery->attemptLog()->sole();
    expect($attempt->number)->toBe(1)->and($attempt->response_status)->toBe(200)->and($attempt->error)->toBeNull();
});

it('rejects a signature computed with another secret or timestamp', function () {
    $signer = new WebhookSigner;
    $body = '{"a":1}';
    $header = $signer->header('secret-a', 1_700_000_000, $body);

    expect($header)->toBe('t=1700000000,v1='.hash_hmac('sha256', '1700000000.'.$body, 'secret-a'))
        ->and($signer->header('secret-b', 1_700_000_000, $body))->not->toBe($header)
        ->and($signer->header('secret-a', 1_700_000_001, $body))->not->toBe($header)
        ->and($signer->header('secret-a', 1_700_000_000, '{"a":2}'))->not->toBe($header);
});

it('only delivers to active endpoints subscribed to the event type', function () {
    Http::fake();
    $all = endpoint(['url' => 'https://all.test/h']);
    $captured = endpoint(['url' => 'https://captured.test/h', 'events' => ['charge.captured']]);
    endpoint(['url' => 'https://created.test/h', 'events' => ['charge.created']]);
    endpoint(['url' => 'https://off.test/h', 'active' => false]);

    publishEvent('charge.captured');

    expect(WebhookDelivery::pluck('webhook_endpoint_id')->all())->toEqualCanonicalizing([$all->id, $captured->id]);
    Http::assertSentCount(2);
});

it('never creates two deliveries for the same event and endpoint', function () {
    Http::fake();
    endpoint();
    $event = publishEvent();

    // O outbox é "pelo menos uma vez": o mesmo evento chega de novo.
    event(new DomainEventPublished($event->id, $event->type, 'charge', $event->aggregate_id, $event->payload, $event->created_at, $event->tenant_id));

    expect(WebhookDelivery::count())->toBe(1);
    Http::assertSentCount(1);
});

it('keeps the surrounding transaction usable after ignoring a duplicate delivery', function () {
    Http::fake();
    endpoint();
    $event = OutboxEvent::query()->create([
        'tenant_id' => TestCase::tenant()->id,
        'type' => 'charge.captured', 'aggregate_type' => 'charge', 'aggregate_id' => (string) Str::uuid7(),
        'payload' => ['charge' => ['id' => 'c1']], 'status' => OutboxStatus::Published, 'created_at' => now(),
    ]);
    $dispatch = fn () => event(new DomainEventPublished($event->id, $event->type, 'charge', $event->aggregate_id, $event->payload, $event->created_at, $event->tenant_id));

    // Como no outbox: o listener roda dentro de uma transação; o duplicado não pode abortá-la.
    DB::transaction(function () use ($dispatch): void {
        $dispatch();
        $dispatch();

        expect(WebhookDelivery::query()->count())->toBe(1);
    });

    expect(WebhookDelivery::query()->count())->toBe(1);
});

it('does not swallow unexpected insert errors', function () {
    Http::fake();
    endpoint();

    // Evento inexistente no outbox: violação de FK, que não pode ser ignorada.
    expect(fn () => event(new DomainEventPublished((string) Str::uuid7(), 'charge.captured', 'charge', 'x', [], now(), TestCase::tenant()->id)))
        ->toThrow(QueryException::class);

    expect(WebhookDelivery::query()->count())->toBe(0);
    Http::assertNothingSent();
});

// --- Retry, backoff e dead-letter ---------------------------------------------------

it('retries with exponential backoff and ends in the dead-letter', function () {
    Http::fake(['client.test/*' => Http::response('boom', 500)]);
    endpoint();
    $this->travelTo(now()->startOfSecond());
    publishEvent();

    $delivery = WebhookDelivery::sole();
    $waits = [];

    foreach ([30, 60, 120] as $expected) {
        $delivery->refresh();
        expect($delivery->status)->toBe(WebhookDeliveryStatus::Pending);
        $waits[] = (int) now()->diffInSeconds($delivery->next_attempt_at);

        $this->travel($expected)->seconds();
        app(WebhookSender::class)->send($delivery->id);
    }

    $delivery->refresh();
    expect($waits)->toBe([30, 60, 120])
        ->and($delivery->status)->toBe(WebhookDeliveryStatus::Dead) // 4ª falha = max_attempts
        ->and($delivery->attempts)->toBe(4)
        ->and($delivery->next_attempt_at)->toBeNull();

    $log = $delivery->attemptLog()->get();
    expect($log->pluck('number')->all())->toBe([1, 2, 3, 4])
        ->and($log->pluck('response_status')->unique()->all())->toBe([500])
        ->and($log->first()->response_body)->toBe('boom')
        ->and($log->first()->error)->toContain('500');

    // Dead-letter não é mais enviado nem pelo varredor.
    Http::assertSentCount(4);
    Artisan::call('webhooks:dispatch-due');
    Http::assertSentCount(4);
});

it('caps the backoff', function () {
    config(['webhooks.backoff_max' => 100]);
    $sender = app(WebhookSender::class);

    expect([$sender->backoff(1), $sender->backoff(2), $sender->backoff(3), $sender->backoff(4), $sender->backoff(20)])->toBe([30, 60, 100, 100, 100]);
});

it('records connection errors and keeps retrying', function () {
    Http::fake(fn () => throw new ConnectionException('Could not resolve host'));
    endpoint();
    publishEvent();

    $delivery = WebhookDelivery::sole();
    expect($delivery->status)->toBe(WebhookDeliveryStatus::Pending)->and($delivery->attempts)->toBe(1);

    $attempt = $delivery->attemptLog()->sole();
    expect($attempt->response_status)->toBeNull()->and($attempt->error)->toContain('Could not resolve host');
});

it('treats redirects as failures and does not follow them', function () {
    Http::fake(['client.test/*' => Http::response('', 302, ['Location' => 'https://elsewhere.test'])]);
    endpoint();
    publishEvent();

    expect(WebhookDelivery::sole()->status)->toBe(WebhookDeliveryStatus::Pending);
    Http::assertSentCount(1);
});

it('succeeds on a later attempt after failing first', function () {
    Http::fakeSequence()->push('', 503)->push('ok', 200);
    endpoint();
    $this->travelTo(now()->startOfSecond());
    publishEvent();

    $delivery = WebhookDelivery::sole();
    $this->travel(31)->seconds();
    Artisan::call('webhooks:dispatch-due');

    $delivery->refresh();
    expect($delivery->status)->toBe(WebhookDeliveryStatus::Delivered)->and($delivery->attempts)->toBe(2)->and($delivery->attemptLog()->count())->toBe(2);
});

it('blocks private and loopback targets (SSRF)', function () {
    Http::fake();
    endpoint(['url' => 'https://127.0.0.1/hook']);
    publishEvent();

    $attempt = WebhookDelivery::sole()->attemptLog()->sole();
    expect($attempt->error)->toContain('private or reserved')->and($attempt->response_status)->toBeNull();
    Http::assertNothingSent();
});

it('stops delivering to a disabled endpoint and dead-letters the delivery', function () {
    Http::fake(['client.test/*' => Http::response('', 500)]);
    $endpoint = endpoint();
    $this->travelTo(now()->startOfSecond());
    publishEvent();

    $endpoint->update(['active' => false]);
    $this->travel(31)->seconds();
    Artisan::call('webhooks:dispatch-due');

    expect(WebhookDelivery::sole()->status)->toBe(WebhookDeliveryStatus::Dead);
    Http::assertSentCount(1);
});

// --- Varredor e reserva ---------------------------------------------------------

it('sweeper only dispatches deliveries that are due', function () {
    Http::fake(['client.test/*' => Http::response('', 500)]);
    endpoint();
    $this->travelTo(now()->startOfSecond());
    publishEvent();
    Http::assertSentCount(1);

    Artisan::call('webhooks:dispatch-due'); // ainda dentro do backoff
    Http::assertSentCount(1);

    $this->travel(30)->seconds();
    Artisan::call('webhooks:dispatch-due');
    Http::assertSentCount(2);
});

it('does not send a delivery that another worker has reserved', function () {
    Http::fake(['client.test/*' => Http::response('', 500)]);
    endpoint();
    $this->travelTo(now()->startOfSecond());
    publishEvent();

    $delivery = WebhookDelivery::sole();
    $delivery->forceFill(['next_attempt_at' => now(), 'locked_until' => now()->addMinute()])->save();

    app(WebhookSender::class)->send($delivery->id);

    Http::assertSentCount(1); // só o envio inicial
    expect($delivery->refresh()->attempts)->toBe(1);

    // A reserva expira sozinha se o worker morrer.
    $this->travel(61)->seconds();
    app(WebhookSender::class)->send($delivery->id);
    Http::assertSentCount(2);
});

// --- Consulta e reenvio manual -------------------------------------------------------

it('shows a delivery with its attempt log and filters the list', function () {
    Http::fake(['client.test/*' => Http::response('', 500)]);
    $endpoint = endpoint();
    publishEvent();
    $delivery = WebhookDelivery::sole();

    $this->getJson("/webhook-deliveries/{$delivery->id}")->assertOk()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonCount(1, 'data.attempt_log')
        ->assertJsonPath('data.attempt_log.0.response_status', 500);

    $this->getJson('/webhook-deliveries?status=pending')->assertOk()->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.attempt_log');
    $this->getJson('/webhook-deliveries?status=dead')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson("/webhook-deliveries?endpoint_id={$endpoint->id}")->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/webhook-deliveries?status=bogus')->assertUnprocessable();
    $this->getJson('/webhook-deliveries/not-a-uuid')->assertNotFound();
});

it('resends a dead-lettered delivery manually and keeps the full history', function () {
    $code = 500;
    Http::fake(function () use (&$code) {
        return Http::response('', $code);
    });
    config(['webhooks.max_attempts' => 1]);
    endpoint();
    publishEvent();

    $delivery = WebhookDelivery::sole();
    expect($delivery->status)->toBe(WebhookDeliveryStatus::Dead);

    $code = 200; // o cliente voltou ao ar
    $this->postJson("/webhook-deliveries/{$delivery->id}/resend")->assertStatus(202)
        ->assertJsonPath('data.status', 'delivered')
        ->assertJsonCount(2, 'data.attempt_log')
        ->assertJsonPath('data.attempts', 1)
        ->assertJsonPath('data.attempt_log.1.number', 2);
});

it('resends an already delivered webhook on demand', function () {
    Http::fake(['client.test/*' => Http::response('ok', 200)]);
    endpoint();
    publishEvent();
    $delivery = WebhookDelivery::sole();

    $this->postJson("/webhook-deliveries/{$delivery->id}/resend")->assertStatus(202);

    Http::assertSentCount(2);
    expect($delivery->refresh()->attemptLog()->count())->toBe(2);
});

it('refuses to resend a delivery that is still queued', function () {
    Http::fake(['client.test/*' => Http::response('', 500)]);
    endpoint();
    publishEvent();
    $delivery = WebhookDelivery::sole();

    $this->postJson("/webhook-deliveries/{$delivery->id}/resend")->assertStatus(409)->assertJsonPath('error.code', 'delivery_pending');
    Http::assertSentCount(1);
});

// --- De ponta a ponta -----------------------------------------------------------------

it('delivers a charge lifecycle through the outbox to the registered endpoint', function () {
    Http::fake(['client.test/*' => Http::response('ok', 200)]);
    endpoint(['events' => ['charge.created', 'charge.authorized']]);

    $id = $this->postJson('/charges', ['amount' => 2500, 'currency' => 'BRL'])->assertCreated()->json('data.id');
    $this->postJson("/charges/{$id}/authorize")->assertOk();
    $this->postJson("/charges/{$id}/capture")->assertOk(); // fora da inscrição

    expect(WebhookDelivery::orderBy('id')->pluck('event_type')->all())->toBe(['charge.created', 'charge.authorized']);
    Http::assertSentCount(2);
    Http::assertSent(fn (Request $r): bool => json_decode($r->body(), true)['data']['charge']['id'] === $id);
});
