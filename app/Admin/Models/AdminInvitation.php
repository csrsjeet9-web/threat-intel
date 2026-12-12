<?php

declare(strict_types=1);

namespace App\Admin\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * A pending invitation. The link is a temporary signed URL that also carries a
 * random token; only its SHA-256 is stored, and it works once.
 *
 * @property int $id
 * @property string $email
 * @property string $name
 * @property int|string|null $tenant_id
 * @property list<string>|null $roles
 * @property string $token_hash
 * @property string|null $invited_by
 * @property CarbonInterface $expires_at
 * @property CarbonInterface|null $accepted_at
 * @property CarbonInterface|null $revoked_at
 * @property int|null $user_id
 */
#[Guarded(['*'])]
#[Hidden(['token_hash'])]
#[Table(name: 'admin_invitations')]
class AdminInvitation extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'roles' => 'array',
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function isUsable(): bool
    {
        return $this->accepted_at === null && $this->revoked_at === null && $this->expires_at->isFuture();
    }
}
