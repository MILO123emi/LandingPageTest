<?php

namespace App\Support\Seo;

use App\Enums\SectionType;
use App\Support\PendingText;
use App\Support\SiteLinks;
use App\Support\SitePage;

/** schema.org description of a shop. Only real data goes in: a missing value has no key. */
final class StructuredData
{
    /** Closed list: `settings.schema_type` can only pick one of these. */
    private const TYPES = ['Store', 'GroceryStore', 'HealthFoodStore', 'HomeGoodsStore'];

    /** @return array<string, mixed> */
    public static function for(SitePage $page, ?string $image): array
    {
        $site = $page->site;
        $type = $site->settings['schema_type'] ?? null;
        $location = $page->section(SectionType::Location);
        $content = $location !== null && $location->is_visible ? $location->content : [];
        $address = $content['address'] ?? null;
        $lat = $content['lat'] ?? null;
        $lng = $content['lng'] ?? null;
        $phone = SiteLinks::whatsappNumber($site);

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => in_array($type, self::TYPES, true) ? $type : 'Store',
            'name' => $site->name,
            'url' => route('site.show', $site->path),
            'description' => $page->description(),
            'image' => $image,
            'telephone' => $phone === null ? null : '+'.$phone,
            'address' => is_string($address) && trim($address) !== '' && ! PendingText::isPending($address)
                ? ['@type' => 'PostalAddress', 'streetAddress' => trim($address), 'addressCountry' => 'HN']
                : null,
            'geo' => is_numeric($lat) && is_numeric($lng)
                ? ['@type' => 'GeoCoordinates', 'latitude' => (float) $lat, 'longitude' => (float) $lng]
                : null,
            'hasMap' => SiteLinks::maps($content),
            'openingHoursSpecification' => array_map(
                fn (array $row): array => ['@type' => 'OpeningHoursSpecification', ...$row],
                HoursParser::parse((array) ($content['hours'] ?? [])),
            ),
            'sameAs' => array_values(array_filter(array_map(
                fn (string $network): ?string => SiteLinks::social($site, $network),
                ['instagram', 'facebook', 'tiktok'],
            ))),
        ], fn (mixed $value): bool => $value !== null && $value !== []);
    }
}
