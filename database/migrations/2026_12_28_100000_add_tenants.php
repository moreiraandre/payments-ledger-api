<?php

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
    private const array TABLES = ['charges', 'webhook_endpoints', 'outbox_events'];

    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name')->unique();
            $table->string('plan', 16)->default('free');
            $table->timestamps();
        });

        DB::statement("ALTER TABLE tenants ADD CONSTRAINT tenants_plan_check CHECK (plan IN ('free', 'pro', 'enterprise'))");

        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->foreignUuid('tenant_id')->nullable()->constrained('tenants')->restrictOnDelete();
                $table->index('tenant_id');
            });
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

    }

    public function down(): void
    {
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
