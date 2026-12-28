<?php

use App\Models\ApiKey;
use App\Models\Charge;
use App\Models\OutboxEvent;
use App\Models\Tenant;
use App\Models\WebhookEndpoint;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const array TABLES = ['api_keys', 'charges', 'webhook_endpoints', 'outbox_events'];

    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name')->unique();
            $table->timestamps();
        });

        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->foreignUuid('tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
                $table->index('tenant_id');
            });
        }

        // Cada nome de cliente das chaves já emitidas vira um tenant.
        foreach (ApiKey::query()->distinct()->pluck('client_name') as $client) {
            if (is_string($client)) {
                ApiKey::query()->where('client_name', $client)->toBase()->update(['tenant_id' => $this->tenantId($client)]);
            }
        }

        // Dados anteriores aos tenants não têm dono conhecido: ficam num tenant à parte.
        foreach ([Charge::query(), WebhookEndpoint::query(), OutboxEvent::query()] as $query) {
            if ($query->exists()) {
                $query->toBase()->update(['tenant_id' => $this->tenantId('legacy')]);
            }
        }

        foreach (self::TABLES as $name) {
            DB::statement("ALTER TABLE {$name} ALTER COLUMN tenant_id SET NOT NULL");
        }

        Schema::table('api_keys', fn (Blueprint $table) => $table->dropColumn('client_name'));
    }

    public function down(): void
    {
        Schema::table('api_keys', fn (Blueprint $table) => $table->string('client_name')->default(''));
        DB::statement('UPDATE api_keys SET client_name = tenants.name FROM tenants WHERE tenants.id = api_keys.tenant_id');

        foreach (self::TABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropConstrainedForeignId('tenant_id'));
        }

        Schema::dropIfExists('tenants');
    }

    private function tenantId(string $name): string
    {
        return Tenant::query()->firstOrCreate(['name' => $name])->id;
    }
};
