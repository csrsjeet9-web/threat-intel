<?php

declare(strict_types=1);

namespace Tests\Support\Abac;

use App\Authorization\PolicyDecisionPoint;
use App\Authorization\PolicyRepository;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * Helpers for the ABAC module tests.
 */
final class AbacFixtures
{
    /**
     * Per-test setup: fixture table, known policies, decision logging to the database.
     *
     * @param  list<array<string, mixed>>|null  $policies
     */
    public static function boot(?array $policies = null): void
    {
        self::schema();
        config([
            'abac.enabled' => true,
            'abac.policies' => $policies ?? self::basePolicies(),
            'abac.policy_sources' => ['config', 'database'],
            'abac.tenancy.enabled' => true,
            'abac.audit.decisions.driver' => 'database',
            'abac.audit.decisions.sample_allow' => 0.0,
            'abac.audit.decisions.sample_deny' => 1.0,
            'abac.audit.require_reason' => false,
            'abac.cache.ttl' => 300,
        ]);
        app(PolicyRepository::class)->flush();
        app(PolicyDecisionPoint::class)->flush();
    }

    public static function schema(): void
    {
        if (Schema::hasTable('abac_test_documents')) {
            return;
        }
        Schema::create('abac_test_documents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->nullable()->index();
            $table->unsignedBigInteger('owner_id')->nullable();
            $table->string('title');
            $table->string('classification')->default('internal');
            $table->string('status')->default('active');
            $table->string('department')->nullable();
            $table->unsignedSmallInteger('clearance_required')->default(0);
            $table->timestamps();
        });
    }

    public static function routes(): void
    {
        Route::middleware(['web', 'auth'])->prefix('abac-docs')->group(function () {
            Route::get('/', [DocumentController::class, 'index']);
            Route::get('/{document}', [DocumentController::class, 'show']);
            Route::patch('/{document}', [DocumentController::class, 'update']);
            Route::delete('/{document}', [DocumentController::class, 'destroy']);
        });
        Route::getRoutes()->refreshNameLookups();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public static function user(int $tenant = 1, array $attributes = []): User
    {
        return User::factory()->create(['tenant_id' => $tenant] + $attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public static function document(User $owner, array $attributes = []): Document
    {
        $document = new Document;
        $document->forceFill($attributes + [
            'tenant_id' => $owner->getAttribute('tenant_id'),
            'owner_id' => $owner->getKey(),
            'title' => 'Doc '.uniqid(),
        ])->save();

        return $document;
    }

    /**
     * The two policies most tests rely on (independent of the app's config/abac.php).
     *
     * @return list<array<string, mixed>>
     */
    public static function basePolicies(): array
    {
        return [
            [
                'key' => 'owner-full-access',
                'effect' => 'allow',
                'actions' => ['view', 'update', 'delete', 'share', 'comment'],
                'resource_type' => '*',
                'condition' => ['eq' => [['attr' => 'resource.owner_id'], ['attr' => 'subject.id']]],
                'priority' => 100,
                'wildcard_type_reviewed' => true,
            ],
            [
                'key' => 'tenant-admin-full-access',
                'effect' => 'allow',
                'actions' => ['*'],
                'resource_type' => ['document'],
                'condition' => ['contains' => [['attr' => 'subject.roles'], 'admin']],
                'priority' => 90,
            ],
        ];
    }
}
