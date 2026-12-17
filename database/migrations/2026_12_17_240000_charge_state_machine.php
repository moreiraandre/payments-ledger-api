<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const STATUSES = "'pending', 'authorized', 'captured', 'refunded', 'failed'";

    public function up(): void
    {
        // Estados antigos (paid/expired/canceled) -> estados da máquina de estados.
        DB::statement("UPDATE charges SET status = 'captured' WHERE status = 'paid'");
        DB::statement("UPDATE charges SET status = 'failed' WHERE status IN ('expired', 'canceled')");
        DB::statement('ALTER TABLE charges DROP CONSTRAINT charges_status_check');
        DB::statement('ALTER TABLE charges ADD CONSTRAINT charges_status_check CHECK (status IN ('.self::STATUSES.'))');

        Schema::create('charge_transitions', function (Blueprint $table): void {
            $table->id();
            $table->foreignUlid('charge_id')->constrained('charges')->restrictOnDelete();
            $table->string('from_status', 16)->nullable();
            $table->string('to_status', 16);
            $table->foreignUlid('ledger_transaction_id')->nullable()->constrained('ledger_transactions')->restrictOnDelete();
            $table->string('reason')->nullable();
            $table->timestampTz('created_at');

            $table->index(['charge_id', 'id']);
        });

        DB::statement('ALTER TABLE charge_transitions ADD CONSTRAINT charge_transitions_from_check CHECK (from_status IS NULL OR from_status IN ('.self::STATUSES.'))');
        DB::statement('ALTER TABLE charge_transitions ADD CONSTRAINT charge_transitions_to_check CHECK (to_status IN ('.self::STATUSES.'))');

        // Histórico auditável: append-only, também contra acesso direto ao banco.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION charge_transitions_append_only() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'charge_transitions is append-only';
            END;
            $$ LANGUAGE plpgsql
        SQL);
        DB::unprepared('CREATE TRIGGER charge_transitions_no_update_delete BEFORE UPDATE OR DELETE ON charge_transitions FOR EACH ROW EXECUTE FUNCTION charge_transitions_append_only()');
    }

    public function down(): void
    {
        Schema::dropIfExists('charge_transitions');
        DB::unprepared('DROP FUNCTION IF EXISTS charge_transitions_append_only()');
        DB::statement("UPDATE charges SET status = 'pending' WHERE status = 'authorized'");
        DB::statement("UPDATE charges SET status = 'paid' WHERE status IN ('captured', 'refunded')");
        DB::statement('ALTER TABLE charges DROP CONSTRAINT charges_status_check');
        DB::statement("ALTER TABLE charges ADD CONSTRAINT charges_status_check CHECK (status IN ('pending', 'paid', 'expired', 'canceled', 'failed'))");
    }
};
