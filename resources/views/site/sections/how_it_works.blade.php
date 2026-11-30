@php
    $variant = \App\Support\Editor\SectionLists::variant($section->type, $content);
    $stepIcons = \App\Support\Editor\SectionLists::STEP_ICONS;
@endphp
<section class="section{{ $alt ? ' alt' : '' }}">
    <div class="wrap">
        <div class="section-head reveal"><h2><x-site.text :value="$content['title'] ?? 'Cómo comprar'" :section="$section" field="title" /></h2></div>
        <ol class="steps{{ $variant === 'icons' ? ' steps-icons' : '' }}" {{ \App\Support\Editor\SectionLists::listAttributes($section, 'steps') }}>
            @foreach (array_slice((array) ($content['steps'] ?? []), 0, 4) as $step)
                <li class="reveal" @if ($editing) data-edit-item="{{ $loop->index }}" @endif>
                    @if ($variant === 'icons')
                        <x-site.icon class="step-icon" :name="$step['icon'] ?? ($stepIcons[$loop->index] ?? 'star')" :section="$section" :field="'steps.'.$loop->index.'.icon'" />
                    @endif
                    <h3><x-site.text :value="$step['title'] ?? ''" :section="$section" :field="'steps.'.$loop->index.'.title'" /></h3>
                    <p><x-site.text :value="$step['body'] ?? ''" :section="$section" :field="'steps.'.$loop->index.'.body'" /></p>
                </li>
            @endforeach
        </ol>
    </div>
</section>
