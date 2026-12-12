<?php

declare(strict_types=1);

namespace App\Admin\Filament\Resources\Groups\Pages;

use App\Admin\Filament\Resources\Groups\AccessGroupResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateAccessGroup extends CreateRecord
{
    use SavesGroups;

    protected static string $resource = AccessGroupResource::class;

    protected static bool $canCreateAnother = false;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return $this->saveGroup(null, $data);
    }
}
