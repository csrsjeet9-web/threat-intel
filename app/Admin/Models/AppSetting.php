<?php

declare(strict_types=1);

namespace App\Admin\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One stored setting. Read and write through App\Admin\Settings\SettingsRepository
 * (typed, cached, encrypted secrets, audited), never directly.
 *
 * @property int $id
 * @property string $group
 * @property string $key
 * @property string|null $value
 * @property bool $is_secret
 * @property string|null $updated_by
 */
class AppSetting extends Model
{
    protected $table = 'app_settings';

    protected $fillable = ['group', 'key', 'value', 'is_secret', 'updated_by'];

    protected $hidden = ['value'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_secret' => 'boolean'];
    }
}
