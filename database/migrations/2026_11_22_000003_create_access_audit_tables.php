<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('access_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('actor_id', 64)->nullable()->index();
            $table->string('tenant_id', 64)->nullable()->index(); // tenant the change belongs to (target's, else actor's)
            $table->string('event', 64);
            $table->string('target_type', 64);
            $table->string('target_id', 64)->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->text('reason')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
            $table->index(['target_type', 'target_id']);
        });

        Schema::create('access_decision_logs', function (Blueprint $table) {
            $table->id();
            $table->string('user_id', 64)->nullable()->index();
            $table->string('tenant_id', 64)->nullable()->index();
            $table->string('action', 64);
            $table->string('resource_type', 128);
            $table->string('resource_id', 64)->nullable();
            $table->boolean('allowed');
            $table->string('reason', 32);
            $table->json('matched');
            $table->boolean('sensitive')->default(false);
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
            $table->index(['resource_type', 'resource_id']);
        });

        // Append-only on PostgreSQL: the database refuses UPDATE, DELETE and TRUNCATE.
        // Retention: drop old partitions or run a purge as a separate, privileged role
        // that disables the trigger in a reviewed maintenance script.
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION abac_forbid_change() RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    RAISE EXCEPTION 'access logs are append-only (% on %)', TG_OP, TG_TABLE_NAME;
                END;
                $$;
                CREATE TRIGGER access_audit_logs_append_only BEFORE UPDATE OR DELETE ON access_audit_logs
                    FOR EACH ROW EXECUTE FUNCTION abac_forbid_change();
                CREATE TRIGGER access_audit_logs_no_truncate BEFORE TRUNCATE ON access_audit_logs
                    FOR EACH STATEMENT EXECUTE FUNCTION abac_forbid_change();
                CREATE TRIGGER access_decision_logs_append_only BEFORE UPDATE OR DELETE ON access_decision_logs
                    FOR EACH ROW EXECUTE FUNCTION abac_forbid_change();
                CREATE TRIGGER access_decision_logs_no_truncate BEFORE TRUNCATE ON access_decision_logs
                    FOR EACH STATEMENT EXECUTE FUNCTION abac_forbid_change();
                SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('access_decision_logs');
        Schema::dropIfExists('access_audit_logs');
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::unprepared('DROP FUNCTION IF EXISTS abac_forbid_change()');
        }
    }
};
