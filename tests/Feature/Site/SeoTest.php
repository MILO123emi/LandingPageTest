<?php

use App\Enums\SectionType;
use App\Models\Category;
use App\Models\Media;
use App\Models\Product;
use App\Models\Section;
use App\Models\Site;
use App\Support\MediaStore;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('public'));

function seoSite(array $settings = [], array $attributes = []): Site
{
    return Site::factory()->create(['name' => 'Tienda Demo', 'path' => 'demo-seo', 'settings' => $settings, ...$attributes]);
}

function photo(Site $site, int $width = 1600, int $height = 1200): Media
{
    static $shade = 0;
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, ++$shade % 255, 120, 60));
    $path = (string) tempnam(sys_get_temp_dir(), 'seo');
    imagejpeg($image, $path);
    $media = MediaStore::fromPath($site, $path, 'Foto');
    unlink($path);

    return $media;
}

/** @return array<string, mixed> */
function jsonLd(string $html): array
{
    preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $match);

    return json_decode($match[1] ?? 'null', true, flags: JSON_THROW_ON_ERROR) ?? [];
}

test('the landing declares title, description, canonical and a share image', function () {
    $site = seoSite(['seo_title' => 'Tienda Demo en La Ceiba', 'description' => 'Frutas y verduras.']);
    $hero = photo($site);
    Section::factory()->for($site)->type(SectionType::Hero, ['title' => 'Hola', 'background_media_id' => $hero->id])->create();
    $url = route('site.show', 'demo-seo');

    $this->get('/demo-seo')->assertOk()
        ->assertSee('<title>Tienda Demo en La Ceiba</title>', false)
        ->assertSee('<meta name="description" content="Frutas y verduras.">', false)
        ->assertSee('<link rel="canonical" href="'.$url.'">', false)
        ->assertSee('<meta property="og:title" content="Tienda Demo en La Ceiba">', false)
        ->assertSee('<meta property="og:image" content="'.route('site.share', ['demo-seo', 'v' => $hero->id]).'">', false)
        ->assertSee('<meta name="twitter:card" content="summary_large_image">', false);
});

test('without a photo the page declares no image and keeps the default icon', function () {
    seoSite();

    $this->get('/demo-seo')->assertOk()
        ->assertDontSee('og:image', false)
        ->assertDontSee('icono.png', false)
        ->assertSee('<meta name="twitter:card" content="summary">', false);
});

test('a photo whose file is gone is not declared', function () {
    $site = seoSite();
    $hero = photo($site);
    Section::factory()->for($site)->type(SectionType::Hero, ['title' => 'Hola', 'background_media_id' => $hero->id])->create();
    Storage::disk('public')->delete($hero->path_original);

    $this->get('/demo-seo')->assertDontSee('og:image', false);
    $this->get('/demo-seo/compartir.jpg')->assertNotFound();
});

test('pending text never reaches the meta tags or the structured data', function () {
    $site = seoSite(['seo_title' => '[PENDIENTE: título]', 'description' => '[PENDIENTE: descripción]']);
    Section::factory()->for($site)->type(SectionType::Location, ['title' => 'Visítanos', 'address' => '[PENDIENTE: dirección]'])->create();

    $html = (string) $this->get('/demo-seo')->assertOk()->getContent();

    expect($html)->toContain('<title>Tienda Demo</title>')
        ->and(Str::before($html, '</head>'))->not->toContain('PENDIENTE')
        ->and(jsonLd($html))->not->toHaveKey('address');
});

test('structured data describes the shop with address, hours, phone and map', function () {
    $site = seoSite(['schema_type' => 'GroceryStore', 'whatsapp' => '50499998888', 'instagram' => 'https://www.instagram.com/demo']);
    Section::factory()->for($site)->type(SectionType::Location, [
        'title' => 'Visítanos', 'address' => 'Barrio Demo, La Ceiba', 'lat' => 15.77, 'lng' => -86.79,
        'hours' => [['days' => 'Lunes a sábado', 'time' => '7:00 a. m. – 5:30 p. m.']],
    ])->create();

    $data = jsonLd((string) $this->get('/demo-seo')->getContent());

    expect($data['@context'])->toBe('https://schema.org')
        ->and($data['@type'])->toBe('GroceryStore')
        ->and($data['name'])->toBe('Tienda Demo')
        ->and($data['telephone'])->toBe('+50499998888')
        ->and($data['address'])->toBe(['@type' => 'PostalAddress', 'streetAddress' => 'Barrio Demo, La Ceiba', 'addressCountry' => 'HN'])
        ->and($data['geo'])->toBe(['@type' => 'GeoCoordinates', 'latitude' => 15.77, 'longitude' => -86.79])
        ->and($data['openingHoursSpecification'][0]['closes'])->toBe('17:30')
        ->and($data['sameAs'])->toBe(['https://www.instagram.com/demo']);
});

test('an unknown business type becomes a plain store and hostile text cannot close the script', function () {
    $site = seoSite(['schema_type' => 'Bank'], ['name' => 'Tienda </script><script>alert(1)</script>']);

    $html = (string) $this->get('/demo-seo')->getContent();

    expect($html)->not->toContain('<script>alert(1)')
        ->and(jsonLd($html)['@type'])->toBe('Store')
        ->and(jsonLd($html)['name'])->toBe($site->name);
});

test('a hidden location section stays out of the structured data', function () {
    $site = seoSite();
    Section::factory()->for($site)->type(SectionType::Location, ['title' => 'Visítanos', 'address' => 'Calle secreta'])->create(['is_visible' => false]);

    expect(jsonLd((string) $this->get('/demo-seo')->getContent()))->not->toHaveKey('address');
});

test('search results are not indexed and catalog pages keep their page number', function () {
    config(['vitrina.indexable' => true]);
    $site = seoSite();
    $category = Category::factory()->for($site)->create(['slug' => 'granos']);
    Product::factory()->count(30)->for($category)->create(['site_id' => $site->id]);

    $this->get('/demo-seo/catalogo?q=arroz')->assertSee('<meta name="robots" content="noindex">', false);
    $this->get('/demo-seo/catalogo?page=2')
        ->assertDontSee('noindex', false)
        ->assertSee('<link rel="canonical" href="'.route('site.catalog', 'demo-seo').'?page=2">', false);
    $this->get('/demo-seo/catalogo/granos?utm=x')
        ->assertSee('<link rel="canonical" href="'.route('site.catalog.category', ['demo-seo', 'granos']).'">', false);
});

test('a product page shares the product photo', function () {
    $site = seoSite();
    $media = photo($site);
    $category = Category::factory()->for($site)->create();
    Product::factory()->for($category)->create(['site_id' => $site->id, 'slug' => 'arroz', 'media_id' => $media->id]);

    $this->get('/demo-seo/producto/arroz')
        ->assertSee('<meta property="og:image" content="'.route('site.share.product', ['demo-seo', 'arroz', 'v' => $media->id]).'">', false);

    $response = $this->get('/demo-seo/producto/arroz/compartir.jpg')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    expect(getimagesizefromstring($response->streamedContent())[0])->toBe(1200);
});

test('the share image is a 1200 by 630 JPEG of the published cover, never the draft one', function () {
    $site = seoSite();
    $published = photo($site);
    $draft = photo($site, 800, 800);
    Section::factory()->for($site)->type(SectionType::Hero, ['title' => 'Hola', 'background_media_id' => $published->id])
        ->create(['draft_content' => ['title' => 'Hola', 'background_media_id' => $draft->id]]);

    $response = $this->get('/demo-seo/compartir.jpg')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $size = getimagesizefromstring($response->streamedContent());

    expect([$size[0], $size[1]])->toBe([1200, 630]);
    Storage::disk('public')->assertExists(dirname($published->path_original).'/compartir.jpg');
    Storage::disk('public')->assertMissing(dirname($draft->path_original).'/compartir.jpg');
});

test('the icon is a 180 pixel PNG made from the logo', function () {
    $site = seoSite();
    $logo = photo($site, 600, 300);
    $site->update(['settings' => ['logo_media_id' => $logo->id]]);

    $this->get('/demo-seo')->assertSee('<link rel="apple-touch-icon" href="'.route('site.icon', ['demo-seo', 'v' => $logo->id]).'">', false);

    $response = $this->get('/demo-seo/icono.png')->assertOk()->assertHeader('Content-Type', 'image/png');
    $size = getimagesizefromstring($response->streamedContent());

    expect([$size[0], $size[1]])->toBe([180, 180]);
});

test('images never come from another site or from a shop that is not live', function () {
    $other = Site::factory()->create(['path' => 'demo-ajena']);
    $foreign = photo($other);
    $site = seoSite(['logo_media_id' => $foreign->id]);
    Section::factory()->for($site)->type(SectionType::Hero, ['title' => 'Hola', 'background_media_id' => $foreign->id])->create();

    $this->get('/demo-seo/compartir.jpg')->assertNotFound();
    $this->get('/demo-seo/icono.png')->assertNotFound();

    Site::factory()->draft()->create(['path' => 'demo-oculta']);
    $this->get('/demo-oculta/compartir.jpg')->assertNotFound();
});
