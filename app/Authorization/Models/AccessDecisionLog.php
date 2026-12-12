<?php

declare(strict_types=1);

namespace App\Authorization\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Append-only log of access decisions (sampled; denials on sensitive resources always).
 *
 * @property int $id
 * @property string|null $user_id
 * @property string|null $tenant_id
 * @property string $action
 * @property string $resource_type
 * @property string|null $resource_id
 * @property bool $allowed
 * @property string $reason
 * @property list<string> $matched
 * @property bool $sensitive
 * @property string|null $ip
 */
#[Fillable([
    'user_id', 'tenant_id', 'action', 'resource_type', 'resource_id',
    'allowed', 'reason', 'matched', 'sensitive', 'ip',
])]
#[Table(name: 'access_decision_logs')]
class AccessDecisionLog extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['allowed' => 'boolean', 'sensitive' => 'boolean', 'matched' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('The access decision log is append-only.'));
        static::deleting(fn () => throw new LogicException('The access decision log is append-only.'));
    }
}
