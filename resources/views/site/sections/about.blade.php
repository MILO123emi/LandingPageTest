<section class="section{{ $alt ? ' alt' : '' }}">
    <div class="wrap about">
        <div class="about-media reveal">
            <x-site.img :media="$page->mediaFor($content['media_id'] ?? null)" sizes="(min-width: 880px) 600px, 100vw" :section="$section" field="media_id" />
        </div>
        <div class="about-text reveal">
            <h2><x-site.text :value="$content['title'] ?? ''" :section="$section" field="title" /></h2>
            @if (! empty($content['body']) || $editing)
                <p class="lead"><x-site.text :value="$content['body'] ?? ''" :section="$section" field="body" /></p>
            @endif
            @if (! empty($content['highlights']) || $editing)
                <ul class="highlights" {{ \App\Support\Editor\SectionLists::listAttributes($section, 'highlights') }}>
                    @foreach (array_slice((array) ($content['highlights'] ?? []), 0, 3) as $highlight)
                        <li @if ($editing) data-edit-item="{{ $loop->index }}" @endif><x-site.icon :name="$highlight['icon'] ?? null" :section="$section" :field="'highlights.'.$loop->index.'.icon'" /><x-site.text :value="$highlight['text'] ?? ''" :section="$section" :field="'highlights.'.$loop->index.'.text'" /></li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
</section>
