<?php

declare(strict_types=1);

namespace App\Authorization\Http\Middleware;

use App\Authorization\Contracts\AccessSubject;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only for the optional PostgreSQL row-level-security mirror. Copies the
 * authenticated subject into session settings that the RLS policies read
 * (app.user_id, app.tenant_id, app.roles, app.groups) and clears them after
 * the response. Does nothing on other drivers.
 *
 * Connection pooling: with Supabase's transaction pooler (port 6543) session
 * settings can bleed between clients. Use the session pooler / direct
 * connection (port 5432) for Laravel, or wrap each unit of work in a
 * transaction and use set_config(..., true).
 */
final class SetDatabaseAccessContext
{
    public function handle(Request $request, Closure $next): Response
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return $next($request);
        }
        $user = $request->user();
        $this->apply($user instanceof AccessSubject ? $user : null);
        try {
            return $next($request);
        } finally {
            $this->apply(null);
        }
    }

    public function apply(?AccessSubject $subject): void
    {
        $principals = $subject?->accessPrincipals() ?? ['user' => [], 'role' => [], 'group' => []];
        $tenant = $subject?->accessSubjectAttributes()[(string) config('abac.tenancy.subject_attribute', 'tenant_id')] ?? null;

        DB::select(
            "select set_config('app.user_id', ?, false), set_config('app.tenant_id', ?, false), "
            ."set_config('app.roles', ?, false), set_config('app.groups', ?, false)",
            [
                $subject?->accessSubjectId() ?? '',
                is_scalar($tenant) ? (string) $tenant : '',
                implode(',', $principals['role']),
                implode(',', $principals['group']),
            ],
        );
    }
}
