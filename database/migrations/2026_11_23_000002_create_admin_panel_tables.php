<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Tables for the admin-panel module. tenant_id columns follow abac-acl
// (unsignedBigInteger; change to uuid() together with that module if needed).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_settings', function (Blueprint $table) {
            $table->id();
            $table->string('group', 64);
            $table->string('key', 64);
            $table->text('value')->nullable();          // JSON, or an encrypted string when is_secret
            $table->boolean('is_secret')->default(false);
            $table->string('updated_by')->nullable();
            $table->timestamps();
            $table->unique(['group', 'key']);
        });

        Schema::create('feature_flag_overrides', function (Blueprint $table) {
            $table->id();
            $table->string('feature', 128);
            $table->string('scope_type', 16);            // global | tenant | user
            $table->string('scope_id', 64)->nullable();
            $table->boolean('active');
            $table->string('updated_by')->nullable();
            $table->timestamps();
            $table->unique(['feature', 'scope_type', 'scope_id']);
        });

        Schema::create('notification_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key', 128)->unique();
            $table->string('subject', 255);
            $table->text('body');
            $table->boolean('enabled')->default(true);
            $table->string('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('admin_invitations', function (Blueprint $table) {
            $table->id();
            $table->string('email');
            $table->string('name');
            $table->unsignedBigInteger('tenant_id')->nullable()->index();
            $table->json('roles')->nullable();
            $table->string('token_hash', 64)->unique();
            $table->string('invited_by')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
            $table->index('email');
        });

        Schema::create('admin_impersonations', function (Blueprint $table) {
            $table->id();
            $table->string('impersonator_id');
            $table->string('impersonated_id');
            $table->string('reason', 500);
            $table->timestamp('started_at');
            $table->timestamp('expires_at');
            $table->timestamp('ended_at')->nullable();
            $table->string('end_reason', 32)->nullable();   // stopped | expired | admin_logged_out | revoked
            $table->string('ip', 45)->nullable();
            $table->timestamps();
            $table->index(['ended_at', 'expires_at']);
        });

        Schema::create('security_events', function (Blueprint $table) {
            $table->id();
            $table->string('type', 32);                  // login_failed | login_succeeded | lockout | blocked_login
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('identifier', 255)->nullable(); // lower-cased login name; prune with the rest of this table
            $table->string('guard', 32)->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->nullable()->index();
            $table->index(['type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('security_events');
        Schema::dropIfExists('admin_impersonations');
        Schema::dropIfExists('admin_invitations');
        Schema::dropIfExists('notification_templates');
        Schema::dropIfExists('feature_flag_overrides');
        Schema::dropIfExists('app_settings');
    }
};
