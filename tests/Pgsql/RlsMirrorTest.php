<?php

// PostgreSQL-only checks for the optional RLS mirror and the append-only log triggers.
// Not part of the default Unit/Feature suites. Run against a scratch database:
//   DB_CONNECTION=pgsql DB_DATABASE=app_test DB_USERNAME=... DB_PASSWORD=... vendor/bin/pest tests/Pgsql
// The role must NOT be a superuser and must not have BYPASSRLS (FORCE RLS then applies to the owner too).

use App\Authorization\AccessControl;
use App\Authorization\Effect;
use App\Authorization\Http\Middleware\SetDatabaseAccessContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\Abac\AbacFixtures;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function abacRlsMigrate(string $mode): void
{
    config([
        'abac.rls.enabled' => true,
        'abac.rls.tables' => [
            'abac_test_documents' => ['type' => 'document', 'mode' => $mode, 'tenant_column' => 'tenant_id', 'owner_column' => 'owner_id', 'key' => 'id'],
        ],
    ]);
    $migration = require database_path('migrations/2026_11_22_000004_create_access_rls_mirror.php');
    $migration->up();
}

/** @return list<int> */
function abacVisibleIds(): array
{
    return array_map(fn ($row) => (int) $row->id, DB::select('select id from abac_test_documents order by id'));
}

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'pgsql') {
        throw new RuntimeException('tests/Pgsql needs DB_CONNECTION=pgsql (see modules/abac-acl/INSTALL.md).');
    }
    $role = DB::selectOne('select rolsuper, rolbypassrls from pg_roles where rolname = current_user');
    if ($role->rolsuper || $role->rolbypassrls) {
        throw new RuntimeException('Connect as a role without SUPERUSER/BYPASSRLS, or RLS is not enforced.');
    }
    AbacFixtures::boot();
    $this->ctx = new SetDatabaseAccessContext;
});

it('isolates tenants in raw SQL that skipped whereAccessible (tenant mode)', function () {
    $a = AbacFixtures::user(tenant: 1);
    $b = AbacFixtures::user(tenant: 2);
    $docA = AbacFixtures::document($a);
    $docB = AbacFixtures::document($b);
    abacRlsMigrate('tenant');

    $this->ctx->apply(null);
    expect(abacVisibleIds())->toBe([]);               // no context: nothing (fail closed)

    $this->ctx->apply($a);
    expect(abacVisibleIds())->toBe([$docA->id]);

    $this->ctx->apply($b);
    expect(abacVisibleIds())->toBe([$docB->id])
        ->and(DB::update('update abac_test_documents set title = ? where id = ?', ['x', $docA->id]))->toBe(0);
});

it('refuses to write a row into another tenant', function () {
    $a = AbacFixtures::user(tenant: 1);
    abacRlsMigrate('tenant');
    $this->ctx->apply($a);

    DB::insert('insert into abac_test_documents (tenant_id, owner_id, title, created_at, updated_at) values (2, ?, ?, now(), now())', [$a->id, 'smuggled']);
})->throws(QueryException::class, 'row-level security');

it('mirrors owner and ACL access in tenant_acl mode', function () {
    $owner = AbacFixtures::user();
    $friend = AbacFixtures::user();
    $blocked = AbacFixtures::user();
    $mine = AbacFixtures::document($owner);
    $shared = AbacFixtures::document($owner);
    $acl = app(AccessControl::class);
    $acl->grant($shared, 'user', $friend->id, ['view']);
    $acl->grant($shared, 'user', $blocked->id, ['view']);
    $acl->grant($shared, 'user', $blocked->id, ['view'], null, 'legal hold', null, Effect::Deny);
    abacRlsMigrate('tenant_acl');

    $this->ctx->apply($owner);
    expect(abacVisibleIds())->toBe([$mine->id, $shared->id]);

    $this->ctx->apply($friend);
    expect(abacVisibleIds())->toBe([$shared->id])
        ->and(DB::update('update abac_test_documents set title = ? where id = ?', ['edited', $shared->id]))->toBe(0); // view only

    $this->ctx->apply($blocked);
    expect(abacVisibleIds())->toBe([]);
});

it('makes the audit log append-only at the database level', function () {
    AbacFixtures::user(); // any change creates audit rows below
    app(AccessControl::class)->grant(AbacFixtures::document(AbacFixtures::user()), 'user', AbacFixtures::user()->id, ['view']);

    DB::delete('delete from access_audit_logs');
})->throws(QueryException::class, 'append-only');
