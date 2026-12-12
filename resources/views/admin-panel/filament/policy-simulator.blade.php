<x-filament-panels::page>
    <form wire:submit="simulate" class="space-y-4">
        {{ $this->form }}
        <x-filament::button type="submit">Explain decision</x-filament::button>
    </form>

    @if ($error)
        <x-filament::section><p class="text-danger-600">{{ $error }}</p></x-filament::section>
    @endif

    @if ($result)
        <x-filament::section>
            <x-slot name="heading">
                Decision:
                <span data-decision="{{ $result['decision']['allowed'] ? 'allow' : 'deny' }}" @class(['text-success-600' => $result['decision']['allowed'], 'text-danger-600' => ! $result['decision']['allowed']])>
                    {{ $result['decision']['allowed'] ? 'ALLOW' : 'DENY' }}
                </span>
                ({{ $result['decision']['reason'] }})
            </x-slot>
            <p>Matched: {{ implode(', ', $result['decision']['matched']) ?: 'nothing' }}</p>
            <p>Tenant guard: {{ $result['tenant_guard'] ? 'passed' : 'FAILED (subject and resource are in different tenants)' }}</p>
        </x-filament::section>

        <x-filament::section heading="Applicable policies (highest priority first; deny overrides allow)">
            <table class="w-full text-sm">
                <thead><tr class="text-left"><th>Policy</th><th>Effect</th><th>Source</th><th>Condition</th><th>Description</th></tr></thead>
                <tbody>
                @forelse ($result['policies'] as $row)
                    <tr>
                        <td class="font-mono">{{ $row['id'] }}</td>
                        <td>{{ $row['effect'] }}</td>
                        <td>{{ $row['source'] }}</td>
                        <td>{{ $row['error'] ? 'error: '.$row['error'] : ($row['matched'] ? 'matched' : 'no match') }}</td>
                        <td>{{ $row['description'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5">No policy applies to this type and action.</td></tr>
                @endforelse
                </tbody>
            </table>
        </x-filament::section>

        @if ($result['acl'])
            <x-filament::section heading="ACL entries on this record">
                <table class="w-full text-sm">
                    <thead><tr class="text-left"><th>Entry</th><th>Principal</th><th>Effect</th><th>Permissions</th><th>Expires</th></tr></thead>
                    <tbody>
                    @foreach ($result['acl'] as $row)
                        <tr @class(['opacity-50' => $row['expired']])>
                            <td class="font-mono">{{ $row['id'] }}</td><td>{{ $row['principal'] }}</td><td>{{ $row['effect'] }}</td>
                            <td>{{ $row['permissions'] }}</td><td>{{ $row['expires_at'] ?? 'never' }}{{ $row['expired'] ? ' (expired)' : '' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </x-filament::section>
        @endif

        <x-filament::section heading="Evaluation context" collapsible collapsed>
            <pre class="text-xs overflow-x-auto">{{ $result['context'] }}</pre>
        </x-filament::section>
    @endif
</x-filament-panels::page>
