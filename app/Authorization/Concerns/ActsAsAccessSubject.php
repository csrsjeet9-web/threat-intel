<?php

declare(strict_types=1);

namespace App\Authorization\Concerns;

use App\Authorization\Conditions\ConditionEvaluator;
use App\Authorization\Models\AccessGroup;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Add to the User model (which then implements AccessSubject).
 * Override extraAccessAttributes() to add subject attributes, or
 * accessRoleSlugs() to read roles from elsewhere (e.g. spatie/laravel-permission).
 */
trait ActsAsAccessSubject
{
    /** @var array<string, mixed>|null */
    private ?array $accessAttributeMemo = null;

    public function accessSubjectId(): string
    {
        $key = $this->getKey();

        return is_int($key) || is_string($key) ? (string) $key : '';
    }

    /**
     * @return array<string, mixed>
     */
    public function accessSubjectAttributes(): array
    {
        if ($this->accessAttributeMemo !== null) {
            return $this->accessAttributeMemo;
        }
        [$roles, $groups] = $this->accessMemberships();

        return $this->accessAttributeMemo = array_merge([
            'id' => ConditionEvaluator::normalize($this->getKey()),
            'tenant_id' => ConditionEvaluator::normalize($this->getAttribute('tenant_id')),
            'department' => $this->getAttribute('department'),
            'clearance' => (int) $this->getAttribute('clearance'),
            'roles' => $roles,
            'groups' => $groups,
        ], $this->extraAccessAttributes());
    }

    /**
     * @return array{user: list<string>, role: list<string>, group: list<string>}
     */
    public function accessPrincipals(): array
    {
        $attributes = $this->accessSubjectAttributes();
        $strings = fn (mixed $values): array => array_values(array_map(
            fn (mixed $v): string => is_scalar($v) ? (string) $v : '',
            is_array($values) ? $values : [],
        ));

        return [
            'user' => [$this->accessSubjectId()],
            'role' => $strings($attributes['roles'] ?? []),
            'group' => $strings($attributes['groups'] ?? []),
        ];
    }

    public function forgetAccessAttributes(): void
    {
        $this->accessAttributeMemo = null;
        $this->unsetRelation('accessGroups');
    }

    /**
     * @return BelongsToMany<AccessGroup, $this>
     */
    public function accessGroups(): BelongsToMany
    {
        return $this->belongsToMany(AccessGroup::class, 'access_group_user', 'user_id', 'access_group_id')->withTimestamps();
    }

    /**
     * @return array<string, mixed>
     */
    protected function extraAccessAttributes(): array
    {
        return [];
    }

    /**
     * Role and group slugs, only from the user's own tenant.
     *
     * @return array{0: list<string>, 1: list<string>}
     */
    protected function accessMemberships(): array
    {
        if ($this->getKey() === null) {
            return [[], []];
        }
        $tenant = $this->getAttribute('tenant_id');
        $groups = $this->accessGroups()
            ->when($tenant === null, fn ($q) => $q->whereNull('access_groups.tenant_id'), fn ($q) => $q->where('access_groups.tenant_id', $tenant))
            ->get(['access_groups.kind', 'access_groups.slug']);
        $roles = [];
        $teams = [];
        foreach ($groups as $group) {
            if ($group->kind === 'role') {
                $roles[] = $group->slug;
            } else {
                $teams[] = $group->slug;
            }
        }

        return [$roles, $teams];
    }
}
