<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outbox_events', function (Blueprint $table): void {
            // O id é o `event_id` entregue aos consumidores (chave de deduplicação).
            $table->ulid('id')->primary();
            $table->string('type');
            $table->string('aggregate_type');
            $table->string('aggregate_id');
            $table->json('payload');
            $table->string('status', 16)->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestampTz('created_at');
            $table->timestampTz('published_at')->nullable();

            $table->index(['aggregate_type', 'aggregate_id']);
        });

        DB::statement("ALTER TABLE outbox_events ADD CONSTRAINT outbox_events_status_check CHECK (status IN ('pending', 'published', 'failed'))");
        // Índice parcial: o varredor só olha para os pendentes.
        DB::statement("CREATE INDEX outbox_events_pending_idx ON outbox_events (id) WHERE status = 'pending'");
    }

    public function down(): void
    {
        Schema::dropIfExists('outbox_events');
    }
};
