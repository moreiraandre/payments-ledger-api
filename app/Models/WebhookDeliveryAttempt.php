<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Log de cada tentativa de entrega (uma linha por requisição ao cliente).
 *
 * @property int $id
 * @property string $webhook_delivery_id
 * @property int $number
 * @property int|null $response_status
 * @property string|null $response_body
 * @property string|null $error
 * @property int $duration_ms
 * @property Carbon $created_at
 */
class WebhookDeliveryAttempt extends Model
{
    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'number' => 'integer',
            'response_status' => 'integer',
            'duration_ms' => 'integer',
        ];
    }
}
