<?php

declare(strict_types=1);

namespace App\Admin\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A row of the database session driver's "sessions" table (SESSION_DRIVER=database).
 * The payload is never read or shown.
 *
 * @property string $id
 * @property int|string|null $user_id
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property int $last_activity
 */
class UserSession extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $table = 'sessions';

    protected $keyType = 'string';

    protected $hidden = ['payload'];

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['last_activity' => 'integer'];
    }
}
