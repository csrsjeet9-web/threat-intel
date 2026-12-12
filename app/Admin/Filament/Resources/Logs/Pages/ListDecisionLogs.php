<?php

declare(strict_types=1);

namespace App\Admin\Filament\Resources\Logs\Pages;

use App\Admin\Filament\Resources\Logs\DecisionLogResource;
use App\Authorization\Models\AccessDecisionLog;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Model;

class ListDecisionLogs extends ListRecords
{
    use ExportsCsv;

    protected static string $resource = DecisionLogResource::class;

    protected function getHeaderActions(): array
    {
        return [$this->exportAction('access_decision_logs')];
    }

    protected function csvHeader(): array
    {
        return ['id', 'created_at', 'user_id', 'tenant_id', 'action', 'resource_type', 'resource_id', 'allowed', 'reason', 'matched', 'sensitive', 'ip'];
    }

    protected function csvRow(Model $record): array
    {
        /** @var AccessDecisionLog $record */
        return [$record->id, $record->getAttribute('created_at'), $record->user_id, $record->tenant_id, $record->action, $record->resource_type, $record->resource_id, $record->allowed, $record->reason, $record->matched, $record->sensitive, $record->ip];
    }
}
