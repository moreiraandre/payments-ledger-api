<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table): void {
            // Saldo materializado em centavos: soma dos débitos menos a soma dos créditos.
            // Só é alterado por PostLedgerTransaction, sob lock da linha da conta.
            $table->bigInteger('balance')->default(0)->after('currency');
        });
    }

    public function down(): void
    {
        Schema::table('accounts', function (Blueprint $table): void {
            $table->dropColumn('balance');
        });
    }
};
