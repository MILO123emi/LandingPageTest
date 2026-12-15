<?php

use App\Support\Theme\CustomPalette;

test('colours that already read are kept as the owner picked them', function () {
    $custom = ['name' => 'Clásica', 'primary' => '#D70512', 'accent' => '#FFD400', 'accent_2' => '#1E3F94'];

    expect(CustomPalette::fit($custom))->toBe($custom);
});

test('a stored palette with a missing or free colour is ignored', function (mixed $custom) {
    expect(CustomPalette::clean($custom))->toBeNull();
})->with([
    'not an array' => ['rojo'],
    'no name' => [['primary' => '#D70512', 'accent' => '#FFD400', 'accent_2' => '#1E3F94']],
    'css word' => [['name' => 'x', 'primary' => 'red', 'accent' => '#FFD400', 'accent_2' => '#1E3F94']],
]);
