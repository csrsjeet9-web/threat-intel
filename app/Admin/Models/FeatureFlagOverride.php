<?php

declare(strict_types=1);

namespace App\Admin\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * A feature flag decision for everyone (global), one tenant, or one user.
 * The source of truth for App\Admin\Features\FeatureFlags; Pennant's own
 * table only caches resolved values and is purged on every change.
 *
 * @property int $id
 * @property string $feature
 * @property string $scope_type
 * @property string|null $scope_id
 * @property bool $active
 * @property string|null $updated_by
 */
#[Fillable(['feature', 'scope_type', 'scope_id', 'active', 'updated_by'])]
#[Table(name: 'feature_flag_overrides')]
class FeatureFlagOverride extends Model
{
    public const SCOPES = ['global', 'tenant', 'user'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
