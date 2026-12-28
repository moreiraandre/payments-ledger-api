<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_keys', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('client_name');
            $table->string('plan', 16);
            $table->char('key_hash', 64)->unique(); // sha256; a chave em si nunca é gravada
            $table->timestampTz('revoked_at')->nullable();
            $table->timestamps();
        });

        DB::statement("ALTER TABLE api_keys ADD CONSTRAINT api_keys_plan_check CHECK (plan IN ('free', 'pro', 'enterprise'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('api_keys');
    }
};
