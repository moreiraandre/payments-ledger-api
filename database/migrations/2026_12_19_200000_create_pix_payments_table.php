<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pix_payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('charge_id')->unique()->constrained('charges')->restrictOnDelete(); // 1 Pix por cobrança
            $table->string('txid', 25)->unique();
            $table->unsignedBigInteger('amount'); // centavos
            $table->text('brcode');
            $table->string('status', 16)->default('pending');
            $table->timestampTz('expires_at');
            $table->timestampTz('paid_at')->nullable();
            $table->string('end_to_end_id', 32)->nullable()->unique();
            $table->timestamps();
        });

        DB::statement("ALTER TABLE pix_payments ADD CONSTRAINT pix_payments_status_check CHECK (status IN ('pending', 'paid'))");
        DB::statement('ALTER TABLE pix_payments ADD CONSTRAINT pix_payments_amount_check CHECK (amount > 0)');
        DB::statement("ALTER TABLE pix_payments ADD CONSTRAINT pix_payments_paid_check CHECK ((status = 'paid') = (paid_at IS NOT NULL AND end_to_end_id IS NOT NULL))");
    }

    public function down(): void
    {
        Schema::dropIfExists('pix_payments');
    }
};
