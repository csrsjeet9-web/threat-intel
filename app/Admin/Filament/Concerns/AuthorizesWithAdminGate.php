<?php

declare(strict_types=1);

namespace App\Admin\Filament\Concerns;

use App\Admin\Authorization\AdminGate;
use BackedEnum;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * For Filament resources: every Filament ability (viewAny, create, update,
 * delete, ...) maps to an admin permission decided by AdminGate (ABAC). An
 * ability that is not mapped is denied, so a new Filament feature never opens
 * up by default.
 */
trait AuthorizesWithAdminGate
{
    /**
     * Filament ability => admin permission (or a list: any of them).
     *
     * @return array<string, string|list<string>>
     */
    abstract protected static function adminPermissions(): array;

    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        $ability = $action instanceof BackedEnum ? (string) $action->value : ($action instanceof UnitEnum ? $action->name : $action);
        $permissions = (array) (static::adminPermissions()[$ability] ?? []);
        $gate = app(AdminGate::class);
        foreach ($permissions as $permission) {
            if ($gate->allows($gate->admin(), $permission, $record)) {
                return Response::allow();
            }
        }

        return Response::deny();
    }
}
