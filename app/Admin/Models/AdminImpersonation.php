<?php

declare(strict_types=1);

namespace App\Admin\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One "log in as" session: who, as whom, why, until when, and how it ended.
 *
 * @property int $id
 * @property string $impersonator_id
 * @property string $impersonated_id
 * @property string $reason
 * @property CarbonInterface $started_at
 * @property CarbonInterface $expires_at
 * @property CarbonInterface|null $ended_at
 * @property string|null $end_reason
 * @property string|null $ip
 */
#[Guarded(['*'])]
#[Table(name: 'admin_impersonations')]
class AdminImpersonation extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'expires_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    /**
     * @param  Builder<AdminImpersonation>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->whereNull('ended_at')->where('expires_at', '>', now());
    }
}
