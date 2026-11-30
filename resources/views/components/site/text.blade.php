@props(['value' => '', 'section' => null, 'field' => null])
@php
    $edit = \App\Support\Editor\SectionFields::markup($section, $field);
@endphp
@if ($edit)<span data-edit="{{ $edit['key'] }}" data-edit-value="{{ $edit['raw'] }}" data-edit-label="{{ $edit['label'] }}" data-edit-max="{{ $edit['max'] }}" @if ($edit['multiline']) data-edit-multiline @endif @if ($edit['required']) data-edit-required @endif>@endif
@foreach (\App\Support\PendingText::lines(is_string($value) ? $value : '') as $line)@if (! $loop->first)<br>@endif @foreach ($line as $segment)@if ($segment['pending'])<span class="pendiente">{{ $segment['text'] }}</span>@else{{ $segment['text'] }}@endif @endforeach @endforeach
@if ($edit)</span>@endif
