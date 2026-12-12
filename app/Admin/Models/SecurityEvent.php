<?php

declare(strict_types=1);

namespace App\Admin\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Login outcomes for the security dashboard and lockout logic.
 * Contains login names and IPs (personal data): prune it (see docs/ADMIN-PANEL.md).
 *
 * @property int $id
 * @property string $type
 * @property int|null $user_id
 * @property string|null $identifier
 * @property string|null $guard
 * @property string|null $ip
 */
#[Fillable(['type', 'user_id', 'identifier', 'guard', 'ip'])]
#[Table(name: 'security_events')]
class SecurityEvent extends Model
{
    public const UPDATED_AT = null;

    public const LOGIN_FAILED = 'login_failed';

    public const LOGIN_SUCCEEDED = 'login_succeeded';

    public const LOCKOUT = 'lockout';

    public const BLOCKED_LOGIN = 'blocked_login';
}
