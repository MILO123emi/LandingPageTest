<?php

namespace App\Support\Seo;

use Illuminate\Support\Str;

/**
 * Turns the owner's free-text schedule ("Lunes a sábado" / "7:00 a. m. – 5:30 p. m.") into
 * schema.org opening hours. All or nothing: a partial schedule would mislead search results.
 */
final class HoursParser
{
    private const DAYS = [
        'lunes' => 'Monday', 'martes' => 'Tuesday', 'miercoles' => 'Wednesday', 'jueves' => 'Thursday',
        'viernes' => 'Friday', 'sabado' => 'Saturday', 'domingo' => 'Sunday',
    ];

    private const TIME = '(\d{1,2})(?::(\d{2}))?\s*(am|pm)?';

    /**
     * @param  array<array-key, mixed>  $rows
     * @return list<array{dayOfWeek: list<string>, opens: string, closes: string}>
     */
    public static function parse(array $rows): array
    {
        $hours = [];

        foreach ($rows as $row) {
            $days = is_array($row) && is_string($row['days'] ?? null) ? self::days($row['days']) : [];
            $time = is_array($row) && is_string($row['time'] ?? null) ? self::normalize($row['time']) : '';

            if ($days === []) {
                return [];
            }

            if ($time === 'cerrado') {
                continue;
            }

            $range = self::range($time);

            if ($range === null) {
                return [];
            }

            $hours[] = ['dayOfWeek' => $days, 'opens' => $range[0], 'closes' => $range[1]];
        }

        return $hours;
    }

    /** Lower case, no accents, single spaces, and "a. m." written as "am". */
    private static function normalize(string $text): string
    {
        $text = Str::squish(Str::lower(Str::ascii($text)));

        return (string) preg_replace('/\b([ap])\.?\s?m\b\.?/', '$1m', $text);
    }

    /** @return list<string> */
    private static function days(string $text): array
    {
        $text = self::normalize($text);
        $all = array_values(self::DAYS);

        if ($text === 'todos los dias') {
            return $all;
        }

        $names = implode('|', array_keys(self::DAYS));

        if (preg_match("/^({$names}) a ({$names})$/", $text, $match) === 1) {
            $from = (int) array_search(self::DAYS[$match[1]], $all, true);
            $to = (int) array_search(self::DAYS[$match[2]], $all, true);

            return $from < $to ? array_slice($all, $from, $to - $from + 1) : [];
        }

        $days = [];

        foreach (preg_split('/\s*(?:,|\by\b)\s*/', $text) ?: [] as $name) {
            if (! isset(self::DAYS[$name])) {
                return [];
            }

            $days[] = self::DAYS[$name];
        }

        return $days;
    }

    /** @return array{string, string}|null opens and closes as HH:MM */
    private static function range(string $text): ?array
    {
        // The dash is already ASCII here: normalize() turns "–" into "-".
        if (preg_match('/^'.self::TIME.'\s*(?:-|\ba\b)\s*'.self::TIME.'$/', $text, $match, PREG_UNMATCHED_AS_NULL) !== 1) {
            return null;
        }

        $opens = self::clock((string) $match[1], $match[2], $match[3]);
        $closes = self::clock((string) $match[4], $match[5], $match[6] ?? null);

        return $opens === null || $closes === null ? null : [$opens, $closes];
    }

    private static function clock(string $hour, ?string $minute, ?string $half): ?string
    {
        $hour = (int) $hour;
        $minute = (int) $minute;

        if ($minute > 59 || ($half === null ? $hour > 23 : $hour < 1 || $hour > 12)) {
            return null;
        }

        if ($half !== null) {
            $hour = $hour % 12 + ($half === 'pm' ? 12 : 0);
        }

        return sprintf('%02d:%02d', $hour, $minute);
    }
}
