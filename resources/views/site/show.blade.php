@php
    $site = $page->site;
    $logo = $page->logo();
    $band = 0;
@endphp
<x-layouts.site :title="$site->settings['seo_title'] ?? $site->name" :description="$page->description()" :tokens="$page->tokens">
    <a class="skip-link" href="#contenido">Saltar al contenido</a>
    @include('site.partials.header')

    <main id="inicio">
        <span id="contenido"></span>
        @foreach ($page->body() as $section)
            @php
                $content = $section->content;
                $banded = ! in_array($section->type, [\App\Enums\SectionType::Hero, \App\Enums\SectionType::Slogan], true);
                $alt = $banded && $band++ % 2 === 1;
            @endphp
            @if ($editing)
                {{-- Edit mode only: a layout-neutral wrapper the editor hangs the section label on. --}}
                <div {{ \App\Support\HtmlAttributes::render([
                    'class' => 'vx-section',
                    'data-section' => $section->id,
                    'data-section-label' => $section->type->label(),
                    'data-section-fixed' => $section->type->isFixed() ? '1' : '0',
                    'data-section-hidden' => $section->is_visible ? '0' : '1',
                    'data-section-variants' => json_encode(\App\Support\Editor\SectionLists::variants($section->type)),
                    'data-section-variant' => \App\Support\Editor\SectionLists::variant($section->type, $content) ?? '',
                ]) }}>
                    @include('site.sections.'.$section->type->value)
                </div>
            @else
                @include('site.sections.'.$section->type->value)
            @endif
        @endforeach
    </main>

    @php
        $footer = $page->section(\App\Enums\SectionType::Footer);
    @endphp
    @include('site.sections.footer', ['content' => $footer?->content ?? [], 'section' => $footer])

    @if ($editing)
        <script type="application/json" id="vx-config">@json($editor)</script>
        <template id="vx-icons">
            @foreach (\App\Support\Icons::SET as $key => $icon)
                <button class="vx-icon" type="button" data-icon="{{ $key }}" aria-pressed="false"><x-site.icon :name="$key" /><span>{{ $icon['label'] }}</span></button>
            @endforeach
        </template>
    @endif
</x-layouts.site>
