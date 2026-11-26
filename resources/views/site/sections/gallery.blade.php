<section class="section{{ $alt ? ' alt' : '' }}">
    <div class="wrap">
        <div class="section-head reveal"><h2><x-site.text :value="$content['title'] ?? 'Así se ve la tienda'" :section="$section" field="title" /></h2></div>
        <div class="gallery reveal" {{ \App\Support\Editor\SectionLists::listAttributes($section, 'items') }}>
            @foreach (array_slice((array) ($content['items'] ?? []), 0, 9) as $item)
                <figure @if ($editing) data-edit-item="{{ $loop->index }}" @endif>
                    <x-site.img :media="$page->mediaFor($item['media_id'] ?? null)" sizes="(min-width: 760px) 400px, 50vw" :section="$section" :field="'items.'.$loop->index.'.media_id'" />
                    @if (! empty($item['caption']) || $editing)
                        <figcaption><x-site.text :value="$item['caption'] ?? ''" :section="$section" :field="'items.'.$loop->index.'.caption'" /></figcaption>
                    @endif
                </figure>
            @endforeach
        </div>
    </div>
</section>
