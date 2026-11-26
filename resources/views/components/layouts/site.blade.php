@props(['title', 'description' => '', 'tokens' => [], 'bodyClass' => null])
<!DOCTYPE html>
<html lang="es-HN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    @if ($description !== '')
        <meta name="description" content="{{ $description }}">
    @endif
    @unless (config('vitrina.indexable'))
        <meta name="robots" content="noindex">
    @endunless
    <x-brand-icons />
    @vite(['resources/css/site.css', 'resources/js/site.ts'])
    {{-- Owner tools load only with a session: customers never download them. --}}
    @auth
        @if (app(\App\Support\Editor\EditMode::class)->active())
            @vite(['resources/css/editor.css', 'resources/js/editor/main.ts'])
        @else
            @vite(['resources/css/admin-bar.css', 'resources/js/admin-bar.ts'])
        @endif
    @endauth
    @if ($tokens !== [])
        <style>:root { {{ \App\Support\Theme\ThemeTokens::inline($tokens) }} }</style>
    @endif
</head>
<body @if ($bodyClass) class="{{ $bodyClass }}" @endif>
    {{ $slot }}
    @auth
        @unless (app(\App\Support\Editor\EditMode::class)->active())
            @include('site.partials.admin-bar')
        @endunless
    @endauth
</body>
</html>
