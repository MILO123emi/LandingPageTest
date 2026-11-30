<?php

use App\Support\Seo\HoursParser;

test('it reads day ranges and single days, and leaves closed days out', function () {
    $hours = HoursParser::parse([
        ['days' => 'Lunes a sábado', 'time' => '7:00 a. m. – 5:30 p. m.'],
        ['days' => 'Domingo', 'time' => '7:00 a. m. – 12:00 p. m.'],
    ]);

    expect($hours)->toBe([
        ['dayOfWeek' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'], 'opens' => '07:00', 'closes' => '17:30'],
        ['dayOfWeek' => ['Sunday'], 'opens' => '07:00', 'closes' => '12:00'],
    ]);

    expect(HoursParser::parse([['days' => 'Domingo', 'time' => 'Cerrado']]))->toBe([]);
});

test('it reads lists of days, every day and 24 hour times', function () {
    expect(HoursParser::parse([['days' => 'Lunes, miércoles y viernes', 'time' => '8:00 a 17:00']]))
        ->toBe([['dayOfWeek' => ['Monday', 'Wednesday', 'Friday'], 'opens' => '08:00', 'closes' => '17:00']]);

    expect(HoursParser::parse([['days' => 'Todos los días', 'time' => '12 a. m. - 11 p. m.']])[0])
        ->toMatchArray(['opens' => '00:00', 'closes' => '23:00']);
});

test('one row it cannot read drops the whole schedule', function (array $row) {
    expect(HoursParser::parse([['days' => 'Lunes', 'time' => '8:00 a. m. – 5:00 p. m.'], $row]))->toBe([]);
})->with([
    'free text time' => [['days' => 'Sábado', 'time' => 'Con cita']],
    'unknown days' => [['days' => 'Feriados', 'time' => '8:00 – 12:00']],
    'impossible hour' => [['days' => 'Sábado', 'time' => '25:00 – 26:00']],
    'pending' => [['days' => '[PENDIENTE: días]', 'time' => '8:00 – 12:00']],
    'missing keys' => [[]],
]);
