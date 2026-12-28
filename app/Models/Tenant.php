<?php

namespace App\Models;

use App\Enums\ApiPlan;
use Database\Factories\TenantFactory;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;
use LogicException;

/**
 * Cliente da API: dono das cobranças e dos webhooks. Autentica-se pelo Sanctum e pode ter várias API keys (tokens).
 *
 * @property string $id
 * @property string $name
 * @property ApiPlan $plan
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'plan'])]
class Tenant extends Model implements AuthenticatableContract
{
    /** @use HasApiTokens<PersonalAccessToken> */
    use Authenticatable, HasApiTokens;

    /** @use HasFactory<TenantFactory> */
    use HasFactory, HasUuids;

    /** @var array<string, mixed> */
    protected $attributes = [
        'plan' => ApiPlan::Free->value,
    ];

    /** O tenant autenticado na requisição; só existe em rotas protegidas por `auth:sanctum`. */
    public static function current(Request $request): self
    {
        $tenant = $request->user('sanctum');

        if (! $tenant instanceof self) {
            throw new LogicException('The request was not authenticated as a tenant.');
        }

        return $tenant;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['plan' => ApiPlan::class];
    }
}
