@if ($favicon = \App\Support\Brand::favicon())
    <link rel="icon" href="{{ $favicon }}" type="image/svg+xml">
@else
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
@endif
<link rel="apple-touch-icon" href="{{ \App\Support\Brand::appleTouchIcon() ?? '/apple-touch-icon.png' }}">
