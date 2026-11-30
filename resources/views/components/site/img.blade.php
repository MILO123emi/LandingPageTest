@props(['media' => null, 'sizes' => '100vw', 'eager' => false, 'alt' => null, 'icon' => 'basket', 'section' => null, 'field' => null])
@php
    $edit = \App\Support\Editor\SectionFields::markup($section, $field, 'media');
@endphp
@if ($media)
    @php
    $srcset = $media->srcset();
@endphp
    <img src="{{ $media->url() }}" @if ($srcset !== '') srcset="{{ $srcset }}" sizes="{{ $sizes }}" @endif alt="{{ $alt ?? $media->alt }}" width="{{ $media->width }}" height="{{ $media->height }}" style="object-position: {{ $media->objectPosition() }}; {{ $media->lqipStyle() }}" @if ($eager) fetchpriority="high" @else loading="lazy" decoding="async" @endif @if ($edit) data-edit-media="{{ $edit['key'] }}" data-edit-value="{{ $edit['raw'] }}" data-edit-label="{{ $edit['label'] }}" @endif {{ $attributes }}>
@else
    <div class="ph" aria-hidden="true" @if ($edit) data-edit-media="{{ $edit['key'] }}" data-edit-value="" data-edit-label="{{ $edit['label'] }}" @endif><x-site.icon :name="$icon" /></div>
@endif
