@php
    $instagram = \App\Support\SiteLinks::social($site, 'instagram');
@endphp
<footer class="site-footer">
    <div class="wrap">
        <x-site.brand :site="$site" :logo="$logo" :href="$brandHref ?? '#inicio'" />
        @if (! empty($content['tagline']) || ($editing ?? false))
            <p><x-site.text :value="$content['tagline'] ?? ''" :section="$section ?? null" field="tagline" /></p>
        @endif
        <nav aria-label="Pie de página">
            <a href="{{ route('home') }}">Todas las tiendas</a>
            @if ($instagram)
                <a href="{{ $instagram }}" target="_blank" rel="noopener">Instagram</a>
            @endif
            @if ($facebook = \App\Support\SiteLinks::social($site, 'facebook'))
                <a href="{{ $facebook }}" target="_blank" rel="noopener">Facebook</a>
            @endif
        </nav>
        <span>© {{ now()->year }} {{ $site->name }}</span>
    </div>
</footer>
