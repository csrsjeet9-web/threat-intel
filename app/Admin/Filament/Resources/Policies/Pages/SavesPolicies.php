<?php

declare(strict_types=1);

namespace App\Admin\Filament\Resources\Policies\Pages;

use App\Admin\AccessControl\PolicyAdmin;
use App\Admin\Filament\Concerns\AdminActions;
use App\Admin\Filament\Resources\Policies\AccessPolicyResource;
use App\Authorization\Exceptions\AccessControlException;
use App\Authorization\Models\AccessPolicy;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

trait SavesPolicies
{
    /**
     * @param  array<string, mixed>  $data
     */
    protected function savePolicy(?AccessPolicy $policy, array $data): AccessPolicy
    {
        $field = ($data['condition_mode'] ?? 'builder') === 'json' ? 'data.condition_json' : 'data.clauses';
        try {
            return app(PolicyAdmin::class)->save(AdminActions::admin(), AdminActions::reason($data), $policy, AccessPolicyResource::toPolicyData($data));
        } catch (ValidationException $e) {
            throw ValidationException::withMessages([$field => $e->validator->errors()->all()]);
        } catch (AccessControlException|AuthorizationException $e) {
            Notification::make()->danger()->title('Not saved')->body($e->getMessage())->send();

            throw new Halt;
        }
    }
}
