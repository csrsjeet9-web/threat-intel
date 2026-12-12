{{-- Put in the <head> of the main app layout: favicon + brand colour from the admin Branding page. --}}
@php($branding = app(\App\Admin\Branding\Branding::class)->toArray())
@if ($branding['favicon_url'])
    <link rel="icon" href="{{ $branding['favicon_url'] }}">
@endif
{{-- primary_color is validated as #rrggbb before it is stored and again when read. --}}
<style>:root { --color-accent: {{ $branding['primary_color'] }}; --brand-primary: {{ $branding['primary_color'] }}; }</style>
