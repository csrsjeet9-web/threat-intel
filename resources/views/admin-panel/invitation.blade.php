<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>Accept invitation · {{ $branding['name'] }}</title>
    @if ($branding['favicon_url'])<link rel="icon" href="{{ $branding['favicon_url'] }}">@endif
    <style>
        :root { --brand: {{ $branding['primary_color'] }}; }
        body { font: 16px/1.5 system-ui, sans-serif; background: #f8fafc; color: #0f172a; margin: 0; display: grid; place-items: center; min-height: 100vh; }
        main { background: #fff; padding: 2rem; border-radius: .75rem; box-shadow: 0 1px 3px rgba(0,0,0,.1); width: min(26rem, calc(100% - 2rem)); }
        label { display: block; font-weight: 600; margin-top: 1rem; }
        input { width: 100%; box-sizing: border-box; padding: .5rem; border: 1px solid #cbd5e1; border-radius: .375rem; font: inherit; }
        button { margin-top: 1.5rem; width: 100%; padding: .6rem; border: 0; border-radius: .375rem; background: var(--brand); color: #fff; font: 600 1rem system-ui, sans-serif; cursor: pointer; }
        .error { color: #b91c1c; font-size: .875rem; }
        @media (prefers-color-scheme: dark) { body { background: #0f172a; color: #e2e8f0; } main { background: #1e293b; } input { background: #0f172a; color: inherit; border-color: #334155; } }
    </style>
</head>
<body>
<main>
    @if ($branding['logo_url'])<img src="{{ $branding['logo_url'] }}" alt="" style="max-height:3rem">@endif
    <h1 style="font-size:1.25rem">Welcome to {{ $branding['name'] }}, {{ $invitation->name }}</h1>
    <p>Choose a password for <strong>{{ $invitation->email }}</strong>.</p>
    <form method="POST" action="{{ $action }}">
        @csrf
        <label for="password">Password</label>
        <input id="password" name="password" type="password" autocomplete="new-password" required>
        <label for="password_confirmation">Confirm password</label>
        <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
        @foreach ($errors->all() as $error)<p class="error">{{ $error }}</p>@endforeach
        <button type="submit">Create my account</button>
    </form>
</main>
</body>
</html>
