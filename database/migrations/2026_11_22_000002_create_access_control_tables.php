<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Roles (job functions) and groups (teams), per tenant. Both can be ACL principals.
        Schema::create('access_groups', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->nullable()->index();
            $table->string('kind', 16);            // role | group
            $table->string('slug', 64);
            $table->string('name');
            $table->timestamps();
            $table->unique(['tenant_id', 'kind', 'slug']);
        });

        Schema::create('access_group_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('access_group_id')->constrained('access_groups')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['access_group_id', 'user_id']);
            $table->index('user_id');
        });

        // ABAC policies managed at runtime (code-reviewed ones live in config/abac.php).
        Schema::create('access_policies', function (Blueprint $table) {
            $table->id();
            $table->string('key', 128)->unique();
            $table->text('description')->nullable();
            $table->string('effect', 8);           // allow | deny
            $table->json('actions');               // ["view","update"] or ["*"]
            $table->string('resource_type', 128)->default('*');
            $table->json('condition');             // JSON condition DSL, never code
            $table->integer('priority')->default(0);
            $table->boolean('enabled')->default(true);
            $table->unsignedInteger('version')->default(1);
            $table->unsignedBigInteger('tenant_id')->nullable()->index(); // null = all tenants
            $table->string('updated_by', 64)->nullable();
            $table->timestamps();
            $table->index(['enabled', 'resource_type']);
        });

        // Per-record ACL. resource_id/principal_id are strings so integer and UUID keys both work.
        Schema::create('access_control_entries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->nullable()->index();
            $table->string('resource_type', 128);
            $table->string('resource_id', 64);
            $table->string('principal_type', 16);  // user | role | group
            $table->string('principal_id', 64);
            $table->unsignedInteger('permissions'); // bitmask, see config abac.acl.permissions
            $table->string('effect', 8)->default('allow');
            $table->timestamp('expires_at')->nullable()->index();
            $table->string('granted_by', 64)->nullable();
            $table->text('reason')->nullable();
            $table->timestamps();
            $table->unique(['resource_type', 'resource_id', 'principal_type', 'principal_id', 'effect'], 'access_control_entries_unique');
            $table->index(['principal_type', 'principal_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('access_control_entries');
        Schema::dropIfExists('access_policies');
        Schema::dropIfExists('access_group_user');
        Schema::dropIfExists('access_groups');
    }
};
