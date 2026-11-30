@php
    $site = $page->site;
    $logo = $page->logo();
    $home = route('site.show', $site->path);
    $showPrices = (bool) ($site->settings['show_prices'] ?? false);
    $contactHref = $home.'#contacto';
    $baseUrl = $page->catalogUrl($category);
    $editing = $editing ?? false;
    // While editing, links between catalog pages keep `?edit=1` and are allowed to navigate.
    $query = [...($term !== '' ? ['q' => $term] : []), ...($editing ? ['edit' => 1] : [])];
    $heading = $category?->name ?? 'Catálogo';
    $total = $products->total();
    $wa = \App\Support\SiteLinks::whatsapp($site, $term !== '' ? 'Hola, ¿tienen '.$term.'?' : null);
@endphp
<x-layouts.site :seo="\App\Support\Seo\PageSeo::catalog($page, $category, $heading, $term, $products->currentPage())" :tokens="$page->tokens" body-class="page-solid">
    <a class="skip-link" href="#contenido">Saltar al contenido</a>
    @include('site.partials.header-inner', ['navLink' => ['label' => 'Inicio', 'href' => $home]])

    <main class="catalog wrap" id="contenido" @if ($editing) data-vx-region="catalog" @endif>
        <nav class="crumbs" aria-label="Ruta" @if ($editing) data-vx-nav @endif>
            <a href="{{ $home }}{{ $editing ? '?edit=1' : '' }}">Inicio</a>
            <span aria-hidden="true">/</span>
            @if ($category)
                <a href="{{ $page->catalogUrl() }}{{ $editing ? '?edit=1' : '' }}">Catálogo</a>
                <span aria-hidden="true">/</span>
                <span aria-current="page">{{ $category->name }}</span>
            @else
                <span aria-current="page">Catálogo</span>
            @endif
        </nav>

        <div class="catalog-head">
            <h1>{{ $heading }}</h1>
            @if ($editing && $category)
                <div class="vx-ui vx-cat-tools">
                    @unless ($category->is_visible)
                        <span class="vx-card-flag vx-card-flag-muted">Oculta para clientes</span>
                    @endunless
                    @if (! $category->isPublished())
                        <span class="vx-card-flag">Nueva · sin publicar</span>
                    @elseif ($category->draft !== null)
                        <span class="vx-card-flag">Cambios sin publicar</span>
                    @endif
                    <button class="vx-btn" type="button" data-vx-edit-category="{{ json_encode([
                        'id' => $category->id,
                        'name' => $category->name,
                        'description' => $category->description,
                        'is_visible' => $category->is_visible,
                        'count' => $category->products_count,
                        'first' => $categories->first()?->is($category) ?? false,
                        'last' => $categories->last()?->is($category) ?? false,
                    ]) }}">Editar categoría</button>
                </div>
            @endif
            <p class="lead" aria-live="polite">
                @if ($term !== '')
                    {{ $total === 1 ? '1 resultado' : $total.' resultados' }} para “{{ $term }}”
                @else
                    {{ $total === 1 ? '1 producto' : $total.' productos' }}
                @endif
            </p>
        </div>

        <form class="search" role="search" method="get" action="{{ $baseUrl }}">
            <label class="visually-hidden" for="q">Buscar productos</label>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
            <input id="q" name="q" type="search" value="{{ $term }}" maxlength="80" placeholder="Buscar por nombre" autocomplete="off" enterkeyhint="search">
            @if ($editing)
                <input type="hidden" name="edit" value="1">
            @endif
            <button class="btn btn-primary" type="submit">Buscar</button>
        </form>

        @if ($categories->count() > 1 || $editing)
            <nav class="chips" aria-label="Categorías" @if ($editing) data-vx-nav @endif>
                <a class="chip" href="{{ $page->catalogUrl().($query ? '?'.http_build_query($query) : '') }}" @if (! $category) aria-current="page" @endif>Todos</a>
                @foreach ($categories as $chip)
                    <a @class(['chip', 'vx-dim' => $editing && ! $chip->is_visible]) href="{{ $page->catalogUrl($chip).($query ? '?'.http_build_query($query) : '') }}" @if ($category?->is($chip)) aria-current="page" @endif>
                        {{ $chip->name }} <span class="chip-n">{{ $chip->products_count }}</span>
                    </a>
                @endforeach
                @if ($editing)
                    <button class="vx-ui vx-chip-add" type="button" data-vx-add-category>
                        <span aria-hidden="true">+</span> Categoría
                    </button>
                @endif
            </nav>
        @endif

        @if ($products->isNotEmpty() || $editing)
            <h2 class="visually-hidden">Productos</h2>
            <div class="grid-products" @if ($editing) data-vx-category="{{ $category?->id }}" @endif>
                @if ($editing)
                    <button class="vx-ui vx-add-card" type="button" data-vx-add-product data-featured="0">
                        <span aria-hidden="true">+</span> Agregar producto
                    </button>
                @endif
                @foreach ($products as $product)
                    @include('site.partials.product-card', ['withCategory' => $category === null])
                @endforeach
            </div>
            @if ($editing)
                <div data-vx-nav>{{ $products->onEachSide(1)->links('site.partials.pager') }}</div>
            @else
                {{ $products->onEachSide(1)->links('site.partials.pager') }}
            @endif
        @else
            <div class="empty">
                @if ($term !== '')
                    <h2>No encontramos “{{ $term }}”</h2>
                    <p>Prueba con otra palabra o pregúntanos por WhatsApp: puede que lo tengamos y aún no esté en el catálogo.</p>
                @elseif ($products->currentPage() > 1)
                    <h2>Esta página no existe</h2>
                    <p>El catálogo tiene menos páginas.</p>
                @else
                    <h2>Todavía no hay productos aquí</h2>
                    <p>Estamos preparando el catálogo. Mientras tanto, pregúntanos por WhatsApp.</p>
                @endif
                <div class="empty-actions">
                    @if ($term !== '' || $category || $products->currentPage() > 1)
                        <a class="btn btn-light-ink" href="{{ $page->catalogUrl() }}">Ver todo el catálogo</a>
                    @else
                        <a class="btn btn-light-ink" href="{{ $home }}">Volver al inicio</a>
                    @endif
                    @if ($wa)
                        <a class="btn btn-primary" href="{{ $wa }}" target="_blank" rel="noopener">Preguntar por WhatsApp</a>
                    @endif
                </div>
            </div>
        @endif
    </main>

    @include('site.sections.footer', ['content' => $page->section(\App\Enums\SectionType::Footer)?->content ?? [], 'brandHref' => $home, 'editing' => false])

    @if ($editing)
        <script type="application/json" id="vx-config">@json($editor)</script>
    @endif
</x-layouts.site>
