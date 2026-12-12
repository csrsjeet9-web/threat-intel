<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Subject attributes used by the default ActsAsAccessSubject trait. Skip or
// adapt this migration if your users table already has equivalents (for a
// UUID tenant key, change tenant_id to ->uuid()).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'tenant_id')) {
                $table->unsignedBigInteger('tenant_id')->nullable()->index();
            }
            if (! Schema::hasColumn('users', 'department')) {
                $table->string('department', 64)->nullable();
            }
            if (! Schema::hasColumn('users', 'clearance')) {
                $table->unsignedSmallInteger('clearance')->default(0);
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['tenant_id']);
            $table->dropColumn(['tenant_id', 'department', 'clearance']);
        });
    }
};
