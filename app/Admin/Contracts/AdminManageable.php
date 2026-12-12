<?php

declare(strict_types=1);

namespace App\Admin\Contracts;

use App\Authorization\Contracts\AccessSubject;

/**
 * The User model, as the admin panel sees it. Implemented through the
 * App\Admin\Concerns\AdminManagedUser trait.
 */
interface AdminManageable extends AccessSubject
{
    public function adminHasMultiFactor(): bool;

    public function isSuspended(): bool;

    public function isLocked(): bool;

    public function mustResetPassword(): bool;
}
