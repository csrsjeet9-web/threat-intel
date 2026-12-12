<?php

declare(strict_types=1);

namespace App\Authorization\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Append-only record of administrative changes to policies, ACL entries, groups
 * and memberships. Updates and deletes are refused here, and by a trigger on
 * PostgreSQL (see the audit migration).
 *
 * @property int $id
 * @property string|null $actor_id
 * @property string|null $tenant_id
 * @property string $event
 * @property string $target_type
 * @property string|null $target_id
 * @property array<string, mixed>|null $before
 * @property array<string, mixed>|null $after
 * @property string|null $reason
 * @property string|null $ip
 */
#[Fillable(['actor_id', 'tenant_id', 'event', 'target_type', 'target_id', 'before', 'after', 'reason', 'ip'])]
#[Table(name: 'access_audit_logs')]
class AccessAuditLog extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('The access audit log is append-only.'));
        static::deleting(fn () => throw new LogicException('The access audit log is append-only.'));
    }
}
