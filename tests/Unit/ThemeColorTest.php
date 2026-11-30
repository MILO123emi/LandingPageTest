<?php

use App\Support\Theme\Color;
use App\Support\Theme\ContrastGuard;
use App\Support\Theme\DerivedPalette;
use App\Support\Theme\ThemeCatalog;

test('contrast follows WCAG', function () {
    expect(round(Color::contrast('#000000', '#FFFFFF'), 2))->toBe(21.0)
        ->and(round(Color::contrast('#767676', '#FFFFFF'), 2))->toBe(4.54)
        ->and(Color::contrast('#ABCDEF', '#ABCDEF'))->toBe(1.0);
});

test('OKLCH goes and comes back to the same colour', function (string $hex) {
    [$l, $c, $h] = Color::toOklch($hex);

    expect(Color::fromOklch($l, $c, $h))->toBe($hex);
})->with(['#3F5F2A', '#A4462A', '#0B5C8C', '#FFFFFF', '#000000', '#7A1F5C']);

test('colours outside sRGB lose chroma but stay valid', function () {
    expect(Color::fromOklch(0.9, 0.4, 140))->toMatch('/^#[0-9A-F]{6}$/');
});

test('the hand-made palettes read well', function (string $key) {
    expect(ContrastGuard::failures(ThemeCatalog::PALETTES[$key]['colors']))->toBe([]);
})->with(array_keys(ThemeCatalog::PALETTES));

test('a palette derived from any readable colour reads well', function (string $primary) {
    $colors = DerivedPalette::from($primary);

    expect(ContrastGuard::failures($colors))->toBe([])
        ->and(array_keys($colors))->toBe(ThemeCatalog::ROLES)
        ->and($colors['primary'])->toBe($primary);
})->with(['#7A1F5C', '#0B5C8C', '#1F2328', '#A8420A', '#2E6B2E', '#5A2D82', '#B3261E', '#595959']);

test('the main colour must carry white text', function () {
    expect(ContrastGuard::primaryReadable('#7A1F5C'))->toBeTrue()
        ->and(ContrastGuard::primaryReadable('#F5D90A'))->toBeFalse()
        ->and(ContrastGuard::primaryReadable('#8A8A8A'))->toBeFalse();
});
