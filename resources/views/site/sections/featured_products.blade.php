@php
    $showPrices = (bool) ($site->settings['show_prices'] ?? false);
@endphp
<section class="section{{ $alt ? ' alt' : '' }}" id="productos">
    <div class="wrap">
        <div class="section-head reveal">
            <h2><x-site.text :value="$content['title'] ?? 'Productos destacados'" :section="$section" field="title" /></h2>
            @if (! empty($content['subtitle']) || $editing)
                <p class="lead"><x-site.text :value="$content['subtitle'] ?? ''" :section="$section" field="subtitle" /></p>
            @endif
        </div>
        <div class="grid-products" @if ($editing) data-vx-region="featured" @endif>
            @foreach ($page->featured as $product)
                @include('site.partials.product-card')
            @endforeach
            @if ($editing)
                <button class="vx-ui vx-add-card" type="button" data-vx-add-product data-featured="1">
                    <span aria-hidden="true">+</span> Agregar producto destacado
                </button>
            @endif
        </div>
        @if ($page->catalogUrl())
            <div class="section-foot reveal">
                @if ($editing)
                    <a class="btn btn-primary" href="{{ $page->catalogUrl() }}?edit=1" data-vx-nav>Editar el catálogo completo</a>
                @else
                    <a class="btn btn-primary" href="{{ $page->catalogUrl() }}">Ver todo el catálogo</a>
                @endif
            </div>
        @endif
    </div>
</section>
