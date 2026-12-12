<x-filament-panels::page>
    <div class="grid gap-6 md:grid-cols-2">
        <x-filament::section heading="Versions">
            <dl class="grid grid-cols-2 gap-1 text-sm">
                @foreach ($versions as $name => $version)<dt>{{ $name }}</dt><dd class="font-mono">{{ $version }}</dd>@endforeach
            </dl>
        </x-filament::section>
        <x-filament::section heading="Runtime">
            <dl class="grid grid-cols-2 gap-1 text-sm">
                @foreach ($drivers as $name => $value)<dt>{{ $name }}</dt><dd class="font-mono">{{ $value }}</dd>@endforeach
                <dt>Maintenance mode</dt><dd>{{ $down ? 'ON' : 'off' }}</dd>
            </dl>
        </x-filament::section>
        <x-filament::section heading="Queue and scheduler">
            <dl class="grid grid-cols-2 gap-1 text-sm">
                <dt>Pending jobs</dt><dd>{{ $queue['pending'] ?? 'n/a (not the database queue)' }}</dd>
                <dt>Failed jobs</dt><dd>{{ $queue['failed'] ?? 'n/a' }}</dd>
                <dt>Scheduler heartbeat</dt>
                <dd>{{ $queue['heartbeat'] ?? 'never' }} {{ $queue['heartbeat_ok'] ? '(ok)' : '(not running: add `php artisan schedule:run` to cron)' }}</dd>
            </dl>
        </x-filament::section>
        <x-filament::section heading="Backups">
            @if (! $backup['recorded'])
                <p class="text-sm">{{ $backup['message'] }} See docs/ADMIN-PANEL.md, "Backups", for the weekly Supabase dump job that reports here.</p>
            @else
                <dl class="grid grid-cols-2 gap-1 text-sm">
                    <dt>Last run</dt><dd>{{ $backup['finished_at'] }} ({{ $backup['age_days'] }} days ago)</dd>
                    <dt>Result</dt><dd>{{ $backup['ok'] ? 'ok' : 'FAILED' }}{{ $backup['stale'] ? ' — older than expected' : '' }}</dd>
                    <dt>File</dt><dd class="font-mono">{{ $backup['file'] ?? '—' }}</dd>
                    <dt>Size</dt><dd>{{ $backup['size'] ?? '—' }}</dd>
                    @if ($backup['message'])<dt>Note</dt><dd>{{ $backup['message'] }}</dd>@endif
                </dl>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
