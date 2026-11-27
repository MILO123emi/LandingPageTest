@php
    $target = $content['cta_target'] ?? 'catalog';
    $ctaHref = match ($target) {
        'whatsapp' => \App\Support\SiteLinks::whatsapp($site) ?? '#contacto',
        'location' => '#ubicacion',
        default => $page->has(\App\Enums\SectionType::FeaturedProducts) ? '#productos' : ($page->catalogUrl() ?? '#contacto'),
    };
    $variant = \App\Support\Editor\SectionLists::variant($section->type, $content);
@endphp
<section class="hero{{ $variant !== 'full' ? ' hero-'.$variant : '' }}">
    <div class="hero-media">
        <x-site.img :media="$page->mediaFor($content['background_media_id'] ?? null)" :eager="true" sizes="100vw" :section="$section" field="background_media_id" />
    </div>
    <div class="wrap">
        @if (! empty($content['eyebrow']) || $editing)
            <p class="eyebrow"><x-site.text :value="$content['eyebrow'] ?? ''" :section="$section" field="eyebrow" /></p>
        @endif
        <h1><x-site.text :value="$content['title'] ?? $site->name" :section="$section" field="title" /></h1>
        @if (! empty($content['subtitle']) || $editing)
            <p><x-site.text :value="$content['subtitle'] ?? ''" :section="$section" field="subtitle" /></p>
        @endif
        <div class="hero-actions">
            <a class="btn btn-primary" href="{{ $ctaHref }}" @if (str_starts_with($ctaHref, 'https://')) target="_blank" rel="noopener" @endif><x-site.text :value="$content['cta_label'] ?? 'Ver productos'" :section="$section" field="cta_label" /></a>
            @if ($target !== 'location' && $page->has(\App\Enums\SectionType::Location))
                <a class="btn btn-light" href="#ubicacion">Cómo llegar</a>
            @endif
        </div>
    </div>
</section>
