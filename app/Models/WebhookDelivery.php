<?php

namespace App\Models;

use App\Enums\WebhookDeliveryStatus;
use App\Http\Middleware\AuthenticateApiKey;
use Illuminate\Contracts\Database\Eloquent\Builder as BuilderContract;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $webhook_endpoint_id
 * @property string $outbox_event_id
 * @property string $event_type
 * @property array<string, mixed> $payload
 * @property WebhookDeliveryStatus $status
 * @property int $attempts
 * @property Carbon|null $next_attempt_at
 * @property Carbon|null $locked_until
 * @property Carbon|null $delivered_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class WebhookDelivery extends Model
{
    use HasUuids {
        resolveRouteBindingQuery as resolveUuidRouteBindingQuery;
    }

    /** @var list<string> */
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'status' => WebhookDeliveryStatus::class,
            'attempts' => 'integer',
            'next_attempt_at' => 'datetime',
            'locked_until' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    /**
     * A entrega pertence ao tenant do endpoint; a de outro tenant não é encontrada (404).
     *
     * @param  Model|BuilderContract  $query
     * @param  mixed  $value
     * @param  string|null  $field
     */
    public function resolveRouteBindingQuery($query, $value, $field = null): BuilderContract
    {
        $tenantId = AuthenticateApiKey::tenantId(request());

        return $this->resolveUuidRouteBindingQuery($query, $value, $field)
            ->whereIn('webhook_endpoint_id', WebhookEndpoint::query()->forTenant($tenantId)->select('id'));
    }

    /**
     * @return BelongsTo<WebhookEndpoint, $this>
     */
    public function endpoint(): BelongsTo
    {
        return $this->belongsTo(WebhookEndpoint::class, 'webhook_endpoint_id');
    }

    /**
     * @return HasMany<WebhookDeliveryAttempt, $this>
     */
    public function attemptLog(): HasMany
    {
        return $this->hasMany(WebhookDeliveryAttempt::class)->orderBy('number');
    }
}
