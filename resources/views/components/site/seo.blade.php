@props(['seo'])
<title>{{ $seo->title }}</title>
<meta name="description" content="{{ $seo->description }}">
@unless (config('vitrina.indexable') && $seo->index)
    <meta name="robots" content="noindex">
@endunless
<link rel="canonical" href="{{ $seo->canonical }}">
<meta property="og:type" content="website">
<meta property="og:locale" content="es_HN">
<meta property="og:title" content="{{ $seo->title }}">
<meta property="og:description" content="{{ $seo->description }}">
<meta property="og:url" content="{{ $seo->canonical }}">
@if ($seo->image)
    <meta property="og:image" content="{{ $seo->image }}">
@endif
<meta name="twitter:card" content="{{ $seo->image ? 'summary_large_image' : 'summary' }}">
@if ($seo->icon)
    <link rel="icon" href="{{ $seo->icon }}" type="image/png">
    <link rel="apple-touch-icon" href="{{ $seo->icon }}">
@else
    <x-brand-icons />
@endif
@if ($seo->jsonLd)
    {{-- @json escapes <, > and &, so owner text cannot close the script. --}}
    <script type="application/ld+json">@json($seo->jsonLd)</script>
@endif
