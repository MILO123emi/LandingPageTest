<?php

use App\Support\Theme\Color;
use App\Support\Theme\ContrastGuard;
use App\Support\Theme\DerivedPalette;
use App\Support\Theme\PhotoPalette;

test('nothing usable gives no colours', function (mixed $palette) {
    expect(PhotoPalette::pick($palette))->toBeNull();
})->with([null, 'red', [[]], [['Vibrant' => 'red']], [['Vibrant' => ['hex' => 'url(x)', 'population' => 3]]]]);

test('the main colour is colourful, common and carries white text', function () {
    $pick = PhotoPalette::pick([
        'Vibrant' => ['hex' => '#1F8FD6', 'population' => 800],
        // Very colourful but only a speck of the photo.
        'LightVibrant' => ['hex' => '#FF2BD1', 'population' => 5],
        'LightMuted' => ['hex' => '#DDE3E8', 'population' => 1200],
    ]);

    [, , $hue] = Color::toOklch($pick['primary']);

    expect($hue)->toBeBetween(220, 260)
        ->and(ContrastGuard::primaryReadable($pick['primary']))->toBeTrue();
});

test('a light photo still gives a dark enough main colour', function () {
    $pick = PhotoPalette::pick(['LightVibrant' => ['hex' => '#FFE066', 'population' => 900]]);

    expect(ContrastGuard::primaryReadable($pick['primary']))->toBeTrue()
        ->and(ContrastGuard::readable(DerivedPalette::from($pick['primary'], $pick['accent_hue'])))->toBeTrue();
});

test('the accent takes the hue farthest from the main colour', function () {
    $pick = PhotoPalette::pick([
        'Vibrant' => ['hex' => '#2E8B3A', 'population' => 900],
        'LightVibrant' => ['hex' => '#F2A23A', 'population' => 300],
    ]);

    [, , $orange] = Color::toOklch('#F2A23A');

    expect($pick['accent_hue'])->toEqualWithDelta($orange, 0.1);
});

test('a photo of one hue or greys gives no accent hue', function () {
    expect(PhotoPalette::pick([
        'Vibrant' => ['hex' => '#2E8B3A', 'population' => 900],
        'DarkVibrant' => ['hex' => '#14501E', 'population' => 300],
    ])['accent_hue'])->toBeNull()
        ->and(PhotoPalette::pick(['Muted' => ['hex' => '#808080', 'population' => 10]])['accent_hue'])->toBeNull();
});

test('clean keeps only known swatches, uppercased', function () {
    expect(PhotoPalette::clean([
        'Vibrant' => ['hex' => '#abcdef', 'population' => '12'],
        'Other' => ['hex' => '#000000', 'population' => 1],
    ]))->toBe(['Vibrant' => ['hex' => '#ABCDEF', 'population' => 12]]);
});
