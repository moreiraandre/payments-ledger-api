<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('charges', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            // Valor em centavos (inteiro), nunca float.
            $table->unsignedBigInteger('amount');
            $table->char('currency', 3);
            $table->string('description')->nullable();
            $table->string('status', 16)->default('pending');
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index('created_at');
        });

        DB::statement('ALTER TABLE charges ADD CONSTRAINT charges_amount_positive_check CHECK (amount > 0)');
        DB::statement("ALTER TABLE charges ADD CONSTRAINT charges_currency_check CHECK (currency ~ '^[A-Z]{3}$')");
        DB::statement("ALTER TABLE charges ADD CONSTRAINT charges_status_check CHECK (status IN ('pending', 'paid', 'expired', 'canceled', 'failed'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('charges');
    }
};
