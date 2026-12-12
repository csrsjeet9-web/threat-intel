<?php

declare(strict_types=1);

namespace App\Admin\Filament\Resources\Policies\Pages;

use App\Admin\Filament\Resources\Policies\AccessPolicyResource;
use App\Authorization\Models\AccessPolicy;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditAccessPolicy extends EditRecord
{
    use SavesPolicies;

    protected static string $resource = AccessPolicyResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var AccessPolicy $record */
        $record = $this->getRecord();

        return [...$data, ...AccessPolicyResource::toFormData($record), 'reason' => null];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var AccessPolicy $record */
        return $this->savePolicy($record, ['key' => $record->key, ...$data]);
    }
}
