<?php

declare(strict_types=1);

namespace App\Admin\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\WithoutIncrementing;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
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
#[Guarded(['*'])]
#[Hidden(['payload'])]
#[Table(name: 'sessions', keyType: 'string')]
#[WithoutIncrementing]
#[WithoutTimestamps]
class UserSession extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['last_activity' => 'integer'];
    }
}
