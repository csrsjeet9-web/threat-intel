<?php

declare(strict_types=1);

namespace App\Admin\Filament\Resources\Logs\Pages;

use App\Admin\Filament\Resources\Logs\AuditLogResource;
use App\Authorization\Models\AccessAuditLog;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Model;

class ListAuditLogs extends ListRecords
{
    use ExportsCsv;

    protected static string $resource = AuditLogResource::class;

    protected function getHeaderActions(): array
    {
        return [$this->exportAction('access_audit_logs')];
    }

    protected function csvHeader(): array
    {
        return ['id', 'created_at', 'actor_id', 'event', 'target_type', 'target_id', 'reason', 'ip', 'before', 'after'];
    }

    protected function csvRow(Model $record): array
    {
        /** @var AccessAuditLog $record */
        return [$record->id, $record->getAttribute('created_at'), $record->actor_id, $record->event, $record->target_type, $record->target_id, $record->reason, $record->ip, $record->before, $record->after];
    }
}
