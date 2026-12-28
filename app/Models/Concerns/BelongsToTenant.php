<?php

namespace App\Models\Concerns;

use App\Http\Middleware\AuthenticateApiKey;
use Illuminate\Contracts\Database\Eloquent\Builder as BuilderContract;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Modelo com dono (`tenant_id`). Nas rotas, o recurso de outro tenant não é encontrado (404).
 * Fora das rotas não há filtro automático: listagens usam o scope `forTenant`.
 */
trait BelongsToTenant
{
    // O binding do HasUuids (que devolve 404 para id malformado) continua valendo, com o filtro por cima.
    use HasUuids {
        resolveRouteBindingQuery as resolveUuidRouteBindingQuery;
    }

    /**
     * @param  Builder<$this>  $query
     */
    #[Scope]
    protected function forTenant(Builder $query, string $tenantId): void
    {
        $query->where($this->qualifyColumn('tenant_id'), $tenantId);
    }

    /**
     * @param  Model|BuilderContract  $query
     * @param  mixed  $value
     * @param  string|null  $field
     */
    public function resolveRouteBindingQuery($query, $value, $field = null): BuilderContract
    {
        return $this->resolveUuidRouteBindingQuery($query, $value, $field)
            ->where($this->qualifyColumn('tenant_id'), AuthenticateApiKey::tenantId(request()));
    }
}
