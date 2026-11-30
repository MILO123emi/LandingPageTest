<x-layouts.site     :seo="new \App\Support\Seo\PageSeo('Nuestras tiendas', 'Las tiendas de la familia en un solo lugar.', route('home'))" :tokens="\App\Support\Theme\ThemeTokens::fromTheme([])">
    @if ($doors->isEmpty())
        <main class="portal-empty"><p>Pronto vas a encontrar nuestras tiendas aquí.</p></main>
    @else
        <main class="portal">
            <h1 class="portal-title">
                @if ($logo = \App\Support\Brand::logo())
                    <span class="portal-logo" style="mask-image: url('{{ $logo }}'); -webkit-mask-image: url('{{ $logo }}')" aria-hidden="true"></span>
                @endif
                <span class="portal-name">{{ config('app.name') }}</span>
                <span class="portal-sub">Elige tu tienda</span>
            </h1>
            @foreach ($doors as $door)
                <a class="door" href="{{ route('site.show', $door['site']->path) }}" style="{{ \App\Support\Theme\ThemeTokens::inline($door['tokens']) }}">
                    @if ($door['background'])
                        <img class="bg" src="{{ $door['background']->url() }}" alt="" style="object-position: {{ $door['background']->objectPosition() }}" @if ($loop->index > 1) loading="lazy" @endif>
                    @else
                        <div class="ph" aria-hidden="true"></div>
                    @endif
                    @if ($door['logo'])
                        <img class="logo" src="{{ $door['logo']->thumbUrl() }}" alt="" width="72" height="72">
                    @else
                        <span class="brand-mark" aria-hidden="true">{{ mb_substr($door['site']->name, 0, 1) }}</span>
                    @endif
                    <h2>{{ $door['site']->name }}</h2>
                    @if (is_string($door['tagline']) && $door['tagline'] !== '')
                        <p>{{ $door['tagline'] }}</p>
                    @endif
                    <span class="go">Entrar a la tienda</span>
                </a>
            @endforeach
        </main>
    @endif
</x-layouts.site>
