@php($impersonation = app(\App\Admin\Accounts\Impersonation::class)->current(session()->driver()))
@if ($impersonation)
    @php($target = auth(config('admin-panel.app_guard', 'web'))->user())
    <div data-admin-impersonation-banner role="alert"
         style="position:sticky;top:0;z-index:9999;display:flex;gap:1rem;align-items:center;justify-content:center;flex-wrap:wrap;padding:.5rem 1rem;background:#b91c1c;color:#fff;font:600 14px/1.4 system-ui,sans-serif">
        <span>
            You are signed in as {{ $target?->getAttribute('name') ?? 'another user' }}
            ({{ $target?->getAttribute('email') }}) until
            {{ \Illuminate\Support\Carbon::createFromTimestamp($impersonation['expires_at'])->format('H:i') }}.
            Everything you do is logged.
        </span>
        <form method="POST" action="{{ route('admin-panel.impersonation.stop') }}" style="margin:0">
            @csrf
            <button type="submit" style="padding:.25rem .75rem;border-radius:.375rem;border:1px solid #fff;background:transparent;color:#fff;font:inherit;cursor:pointer">
                Stop impersonating
            </button>
        </form>
    </div>
@endif
