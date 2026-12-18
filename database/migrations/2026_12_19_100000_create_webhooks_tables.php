<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_endpoints', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('url', 2048);
            $table->text('secret'); // criptografado pela aplicação
            $table->jsonb('events'); // ["*"] ou tipos como "charge.captured"
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('webhook_deliveries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('webhook_endpoint_id')->constrained('webhook_endpoints')->cascadeOnDelete();
            $table->foreignUuid('outbox_event_id')->constrained('outbox_events')->restrictOnDelete();
            $table->string('event_type', 64);
            $table->jsonb('payload'); // corpo enviado ao cliente
            $table->string('status', 16)->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0); // do ciclo atual (zera no reenvio manual)
            $table->timestampTz('next_attempt_at')->nullable();
            $table->timestampTz('locked_until')->nullable();
            $table->timestampTz('delivered_at')->nullable();
            $table->timestamps();

            // Entrega "pelo menos uma vez" do outbox: o mesmo evento nunca gera duas entregas por endpoint.
            $table->unique(['webhook_endpoint_id', 'outbox_event_id']);
            $table->index(['status', 'created_at']);
        });

        DB::statement("ALTER TABLE webhook_deliveries ADD CONSTRAINT webhook_deliveries_status_check CHECK (status IN ('pending', 'delivered', 'dead'))");
        DB::statement("CREATE INDEX webhook_deliveries_due_idx ON webhook_deliveries (next_attempt_at) WHERE status = 'pending'");

        Schema::create('webhook_delivery_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('webhook_delivery_id')->constrained('webhook_deliveries')->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->text('response_body')->nullable();
            $table->text('error')->nullable();
            $table->unsignedInteger('duration_ms');
            $table->timestampTz('created_at');

            $table->unique(['webhook_delivery_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_delivery_attempts');
        Schema::dropIfExists('webhook_deliveries');
        Schema::dropIfExists('webhook_endpoints');
    }
};
