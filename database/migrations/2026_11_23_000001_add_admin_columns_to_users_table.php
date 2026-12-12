<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Account-state and Filament MFA columns used by the admin-panel module.
// The MFA secret and recovery codes are stored encrypted (model casts).
return new class extends Migration
{
    /** @var list<string> */
    private array $columns = [
        'suspended_at', 'suspension_reason', 'locked_until', 'failed_login_count', 'last_login_at',
        'password_reset_required_at', 'app_authentication_secret', 'app_authentication_recovery_codes',
        'has_email_authentication',
    ];

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('suspended_at')->nullable()->index();
            $table->string('suspension_reason', 500)->nullable();
            $table->timestamp('locked_until')->nullable()->index();
            $table->unsignedSmallInteger('failed_login_count')->default(0);
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('password_reset_required_at')->nullable();
            $table->text('app_authentication_secret')->nullable();
            $table->text('app_authentication_recovery_codes')->nullable();
            $table->boolean('has_email_authentication')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['suspended_at']);
            $table->dropIndex(['locked_until']);
            $table->dropColumn($this->columns);
        });
    }
};
