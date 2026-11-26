@php
    $bar = \App\Support\AdminBar::for(auth()->user(), app(\App\Support\CurrentSite::class)->get(), request()->routeIs('site.show'));
    $label = $bar['current']['name'] ?? 'Tus tiendas';
@endphp
<nav class="vxb" aria-label="Administración">
    <div class="vxb-switch">
        <button class="vxb-store" type="button" aria-expanded="false" aria-controls="vxb-menu" @if ($bar['current']) aria-label="{{ $label }}. Cambiar de tienda" @endif>
            @if ($bar['current']['logo'] ?? null)
                <img src="{{ $bar['current']['logo'] }}" alt="" width="28" height="28">
            @endif
            <span class="vxb-name">{{ $label }}</span>
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 15 6-6 6 6"/></svg>
        </button>
        <div class="vxb-menu" id="vxb-menu" hidden>
            <p class="vxb-label">Tus tiendas</p>
            @foreach ($bar['sites'] as $item)
                <a href="{{ $item['url'] }}" @if ($item['current']) aria-current="page" @endif>
                    @if ($item['logo'])
                        <img src="{{ $item['logo'] }}" alt="" width="32" height="32">
                    @else
                        <span class="vxb-initial" aria-hidden="true">{{ mb_substr($item['name'], 0, 1) }}</span>
                    @endif
                    <span>{{ $item['name'] }}</span>
                </a>
            @endforeach
            <a class="vxb-portal" href="{{ route('home') }}" @if ($bar['onPortal']) aria-current="page" @endif>Portada con todas las tiendas</a>
            <a class="vxb-narrow" href="{{ $bar['panelUrl'] }}">Panel</a>
            <button class="vxb-narrow" type="submit" form="vxb-logout">Salir</button>
        </div>
    </div>
    @if ($bar['editUrl'])
        <a class="vxb-link vxb-main" href="{{ $bar['editUrl'] }}">Editar<span class="vxb-wide"> página</span></a>
    @endif
    <a class="vxb-link vxb-wide" href="{{ $bar['panelUrl'] }}">Panel</a>
    <button class="vxb-link vxb-wide" type="submit" form="vxb-logout">Salir</button>
    <form method="POST" action="{{ route('logout') }}" id="vxb-logout" hidden>
        @csrf
        <input type="hidden" name="return_to" value="{{ request()->getRequestUri() }}">
    </form>
</nav>
