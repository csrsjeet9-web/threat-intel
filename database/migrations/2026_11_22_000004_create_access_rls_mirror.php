<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Optional PostgreSQL row-level-security mirror. Does nothing unless the
| connection is pgsql AND config('abac.rls.enabled') is true when it runs.
| To turn it on later: set ABAC_RLS_ENABLED=true and configure abac.rls.tables,
| then copy this file to a new timestamp and migrate.
|
| The app remains the primary enforcement point (Gate + whereAccessible). RLS is
| a second wall: a query that forgot whereAccessible(), a raw DB::select, or a
| leaked database credential still cannot cross tenants (and, in tenant_acl
| mode, cannot read records that are neither owned nor shared).
|
| RLS is skipped for superusers and roles with BYPASSRLS. Check the role Laravel
| connects as:  select rolname, rolsuper, rolbypassrls from pg_roles where rolname = current_user;
| On Supabase, connect Laravel as a dedicated role without BYPASSRLS (not
| "postgres" or "service_role") for this mirror to have any effect.
*/
return new class extends Migration
{
    public function up(): void
    {
        if (! $this->active()) {
            return;
        }

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION abac_setting(name text) RETURNS text
                LANGUAGE sql STABLE AS $$ SELECT nullif(current_setting(name, true), '') $$
            SQL);

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION abac_acl(p_type text, p_id text, p_bit integer, p_effect text) RETURNS boolean
                LANGUAGE sql STABLE SET search_path FROM CURRENT AS $$
                SELECT EXISTS (
                    SELECT 1 FROM access_control_entries e
                    WHERE e.resource_type = p_type
                      AND e.resource_id = p_id
                      AND e.effect = p_effect
                      AND (e.permissions & p_bit) <> 0
                      AND (e.expires_at IS NULL OR e.expires_at > now())
                      AND (
                           (e.principal_type = 'user'  AND e.principal_id = abac_setting('app.user_id'))
                        OR (e.principal_type = 'role'  AND e.principal_id = ANY (string_to_array(coalesce(abac_setting('app.roles'), ''), ',')))
                        OR (e.principal_type = 'group' AND e.principal_id = ANY (string_to_array(coalesce(abac_setting('app.groups'), ''), ',')))
                      )
                )
            $$
            SQL);

        /** @var array<string, int> $bits */
        $bits = (array) config('abac.acl.permissions', []);

        foreach ($this->tables() as $table => $options) {
            $t = $this->ident($table);
            $tenant = $this->ident($options['tenant_column'] ?? 'tenant_id');
            $mode = $options['mode'] ?? 'tenant';

            DB::statement("ALTER TABLE {$t} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$t} FORCE ROW LEVEL SECURITY");
            DB::statement("CREATE POLICY abac_tenant ON {$t} AS RESTRICTIVE FOR ALL
                USING ({$tenant}::text = abac_setting('app.tenant_id'))
                WITH CHECK ({$tenant}::text = abac_setting('app.tenant_id'))");

            if ($mode !== 'tenant_acl') {
                DB::statement("CREATE POLICY abac_rows ON {$t} AS PERMISSIVE FOR ALL USING (true) WITH CHECK (true)");

                continue;
            }

            $type = DB::getPdo()->quote((string) ($options['type'] ?? $table));
            $owner = $this->ident($options['owner_column'] ?? 'owner_id');
            $key = $this->ident($options['key'] ?? 'id');
            $me = "{$owner}::text = abac_setting('app.user_id')";
            foreach (['SELECT' => 'view', 'UPDATE' => 'update', 'DELETE' => 'delete'] as $command => $permission) {
                $bit = (int) ($bits[$permission] ?? 0);
                $name = 'abac_'.strtolower($command);
                $allow = "({$me} OR abac_acl({$type}, {$key}::text, {$bit}, 'allow'))";
                $notDenied = "NOT abac_acl({$type}, {$key}::text, {$bit}, 'deny')";
                DB::statement("CREATE POLICY {$name} ON {$t} AS PERMISSIVE FOR {$command} USING ({$allow})");
                DB::statement("CREATE POLICY {$name}_not_denied ON {$t} AS RESTRICTIVE FOR {$command} USING ({$notDenied})");
            }
            DB::statement("CREATE POLICY abac_insert ON {$t} AS PERMISSIVE FOR INSERT WITH CHECK ({$me})");
        }
    }

    public function down(): void
    {
        if (! $this->active()) {
            return;
        }
        foreach ($this->tables() as $table => $options) {
            $t = $this->ident($table);
            foreach (['abac_tenant', 'abac_rows', 'abac_select', 'abac_select_not_denied', 'abac_update',
                'abac_update_not_denied', 'abac_delete', 'abac_delete_not_denied', 'abac_insert'] as $policy) {
                DB::statement("DROP POLICY IF EXISTS {$policy} ON {$t}");
            }
            DB::statement("ALTER TABLE {$t} NO FORCE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$t} DISABLE ROW LEVEL SECURITY");
        }
        DB::unprepared('DROP FUNCTION IF EXISTS abac_acl(text, text, integer, text)');
        DB::unprepared('DROP FUNCTION IF EXISTS abac_setting(text)');
    }

    private function active(): bool
    {
        return DB::connection()->getDriverName() === 'pgsql' && (bool) config('abac.rls.enabled', false);
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function tables(): array
    {
        /** @var array<string, array<string, string>> $tables */
        $tables = (array) config('abac.rls.tables', []);

        return $tables;
    }

    private function ident(string $name): string
    {
        if (preg_match('/^[a-z_][a-z0-9_]*$/', $name) !== 1) {
            throw new InvalidArgumentException("Unsafe identifier '{$name}' in abac.rls config.");
        }

        return '"'.$name.'"';
    }
};
