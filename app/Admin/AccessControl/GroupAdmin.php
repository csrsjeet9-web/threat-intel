<?php

declare(strict_types=1);

namespace App\Admin\AccessControl;

use App\Admin\Audit\AdminAudit;
use App\Admin\Authorization\AdminGate;
use App\Authorization\AccessControl;
use App\Authorization\Contracts\AccessSubject;
use App\Authorization\Exceptions\AccessControlException;
use App\Authorization\Models\AccessGroup;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\Eloquent\Model;

/**
 * Roles and groups (access_groups) and their membership. AccessGroup and
 * AccessControl audit and flush caches themselves; this adds authorisation,
 * the tenant rule and the privileged-role rule (only a super-admin changes
 * who holds an admin role, so nobody can promote themselves).
 */
final class GroupAdmin
{
    public function __construct(
        private readonly AdminGate $gate,
        private readonly AdminAudit $audit,
        private readonly AccessControl $access,
        private readonly Config $config,
    ) {}

    /**
     * @param  array{kind: string, slug: string, name: string, tenant_id?: int|string|null}  $data
     */
    public function save(AccessSubject $admin, string $reason, ?AccessGroup $group, array $data): AccessGroup
    {
        $group ??= new AccessGroup;
        if (! $this->gate->crossTenant($admin)) {
            $data['tenant_id'] = $this->gate->tenantOf($admin);
        }
        if ($group->exists) {
            $this->gate->authorize($admin, 'groups.manage', $group);
            $this->assertNotPrivileged($admin, $group->slug, $group->kind);
        }
        $this->assertNotPrivileged($admin, $data['slug'], $data['kind']);
        $group->fill($data);
        $this->gate->authorize($admin, 'groups.manage', $group);

        return $this->audit->within($admin, $reason, function () use ($group): AccessGroup {
            $group->save();

            return $group;
        });
    }

    public function delete(AccessSubject $admin, string $reason, AccessGroup $group): void
    {
        $this->gate->authorize($admin, 'groups.manage', $group);
        $this->assertNotPrivileged($admin, $group->slug, $group->kind);
        $this->audit->within($admin, $reason, function () use ($group): void {
            $group->users()->detach();
            $group->delete();
        });
    }

    public function addMember(AccessSubject $admin, string $reason, AccessGroup $group, Model&AccessSubject $user): void
    {
        $this->gate->authorize($admin, 'groups.manage', $group);
        $this->assertNotPrivileged($admin, $group->slug, $group->kind);
        $this->access->addMember($group, $user, $admin, AdminAudit::assertReason($reason));
        $this->gate->flush();
    }

    public function removeMember(AccessSubject $admin, string $reason, AccessGroup $group, Model&AccessSubject $user): void
    {
        $this->gate->authorize($admin, 'groups.manage', $group);
        $this->assertNotPrivileged($admin, $group->slug, $group->kind);
        $this->access->removeMember($group, $user, $admin, AdminAudit::assertReason($reason));
        $this->gate->flush();
    }

    private function assertNotPrivileged(AccessSubject $admin, string $slug, string $kind): void
    {
        $privileged = (array) $this->config->get('admin-panel.privileged_roles', []);
        $isSuper = in_array('super-admin', (array) ($admin->accessSubjectAttributes()['roles'] ?? []), true);
        if ($kind === 'role' && in_array($slug, $privileged, true) && ! $isSuper) {
            throw AccessControlException::because("Only a super-admin can change the '{$slug}' role.");
        }
    }
}
