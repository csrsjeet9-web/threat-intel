<?php

declare(strict_types=1);

namespace App\Admin\Monitoring;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams a query as CSV, in chunks, capped at admin-panel.monitoring.export_max_rows.
 * Cells that a spreadsheet would treat as a formula (= + - @ tab CR) are
 * prefixed with a quote (CSV/formula injection, ASVS 1.2.10).
 */
final class CsvExport
{
    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $header
     * @param  Closure(TModel): list<mixed>  $row
     */
    public static function download(string $filename, Builder $query, array $header, Closure $row): StreamedResponse
    {
        $max = (int) config('admin-panel.monitoring.export_max_rows', 50000);

        return response()->streamDownload(function () use ($query, $header, $row, $max): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fputcsv($out, $header, escape: '');
            $written = 0;
            foreach ($query->lazyById(500) as $model) {
                if ($written++ >= $max) {
                    break;
                }
                fputcsv($out, array_map(self::cell(...), $row($model)), escape: '');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'X-Content-Type-Options' => 'nosniff']);
    }

    public static function cell(mixed $value): string
    {
        $value = match (true) {
            $value === null => '',
            is_bool($value) => $value ? 'true' : 'false',
            is_scalar($value) => (string) $value,
            $value instanceof \DateTimeInterface => $value->format('Y-m-d H:i:s'),
            default => (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        };

        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
