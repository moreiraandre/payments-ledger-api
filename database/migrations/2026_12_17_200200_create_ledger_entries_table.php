<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('ledger_transaction_id')->constrained('ledger_transactions')->restrictOnDelete();
            $table->uuid('account_id');
            $table->string('direction', 6);
            // Valor em centavos (menor unidade da moeda), sempre positivo; o sinal vem de `direction`.
            $table->unsignedBigInteger('amount');
            $table->char('currency', 3);
            $table->timestamps();

            // Moeda da entrada deve ser a da conta.
            $table->foreign(['account_id', 'currency'])
                ->references(['id', 'currency'])->on('accounts')
                ->restrictOnDelete();

            $table->index('ledger_transaction_id');
            // Saldo e extrato por conta.
            $table->index(['account_id', 'id']);
        });

        DB::statement("ALTER TABLE ledger_entries ADD CONSTRAINT ledger_entries_direction_check CHECK (direction IN ('debit', 'credit'))");
        DB::statement('ALTER TABLE ledger_entries ADD CONSTRAINT ledger_entries_amount_positive_check CHECK (amount > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('ledger_entries');
    }
};
