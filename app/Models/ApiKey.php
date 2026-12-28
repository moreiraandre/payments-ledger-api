<?php

namespace App\Models;

use App\Enums\ApiPlan;
use Database\Factories\ApiKeyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $tenant_id
 * @property ApiPlan $plan
 * @property string $key_hash
 * @property Carbon|null $revoked_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['tenant_id', 'plan', 'key_hash', 'revoked_at'])]
#[Hidden(['key_hash'])]
class ApiKey extends Model
{
    /** @use HasFactory<ApiKeyFactory> */
    use HasFactory, HasUuids;

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'plan' => ApiPlan::class,
            'revoked_at' => 'datetime',
        ];
    }

    /** Chave nova em texto puro: só existe na memória de quem a criou. */
    public static function generatePlainText(): string
    {
        return 'sk_'.bin2hex(random_bytes(32));
    }

    /** A chave tem 256 bits aleatórios, então um hash rápido basta e permite buscar pelo índice. */
    public static function hash(string $plainText): string
    {
        return hash('sha256', $plainText);
    }
}
