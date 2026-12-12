<?php

declare(strict_types=1);

namespace App\Admin\Models;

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
class FeatureFlagOverride extends Model
{
    public const SCOPES = ['global', 'tenant', 'user'];

    protected $table = 'feature_flag_overrides';

    protected $fillable = ['feature', 'scope_type', 'scope_id', 'active', 'updated_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
