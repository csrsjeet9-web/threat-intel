<?php

declare(strict_types=1);

namespace App\Admin\Filament\Resources\Policies\Pages;

use App\Admin\Filament\Resources\Policies\AccessPolicyResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateAccessPolicy extends CreateRecord
{
    use SavesPolicies;

    protected static string $resource = AccessPolicyResource::class;

    protected static bool $canCreateAnother = false;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return $this->savePolicy(null, $data);
    }
}
