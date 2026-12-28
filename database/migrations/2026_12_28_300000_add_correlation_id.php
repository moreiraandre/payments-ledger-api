<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['outbox_events', 'webhook_deliveries'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->string('correlation_id', 128)->nullable());
        }
    }

    public function down(): void
    {
        foreach (['outbox_events', 'webhook_deliveries'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('correlation_id'));
        }
    }
};
