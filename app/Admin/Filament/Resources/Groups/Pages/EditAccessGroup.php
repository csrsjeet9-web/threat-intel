<?php

declare(strict_types=1);

namespace App\Admin\Filament\Resources\Groups\Pages;

use App\Admin\Filament\Resources\Groups\AccessGroupResource;
use App\Authorization\Models\AccessGroup;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditAccessGroup extends EditRecord
{
    use SavesGroups;

    protected static string $resource = AccessGroupResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var AccessGroup $record */
        return $this->saveGroup($record, $data);
    }
}
