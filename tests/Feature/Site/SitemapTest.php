<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\Site;

test('the sitemap lists the home page and what each live shop has published', function () {
    $site = Site::factory()->create(['path' => 'demo-mapa']);
    $category = Category::factory()->for($site)->create(['slug' => 'granos']);
    Product::factory()->for($category)->create(['site_id' => $site->id, 'slug' => 'arroz']);
    Product::factory()->unpublished()->for($category)->create(['site_id' => $site->id, 'slug' => 'borrador']);
    Product::factory()->for($category)->create(['site_id' => $site->id, 'slug' => 'oculto', 'is_visible' => false]);
    $other = Site::factory()->create(['path' => 'demo-otra']);
    Site::factory()->draft()->create(['path' => 'demo-oculta']);

    $response = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml');

    $xml = simplexml_load_string((string) $response->getContent());
    $urls = [];

    foreach ($xml->url as $url) {
        $urls[] = (string) $url->loc;
    }

    expect($urls)->toEqualCanonicalizing([
        route('home'),
        route('site.show', 'demo-mapa'),
        route('site.catalog', 'demo-mapa'),
        route('site.catalog.category', ['demo-mapa', 'granos']),
        route('site.product', ['demo-mapa', 'arroz']),
        route('site.show', $other->path),
    ]);
});

test('robots lets search engines in and names the sitemap only after launch', function () {
    $this->get('/robots.txt')->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertSee("User-agent: *\nDisallow:\n", false)
        ->assertDontSee('Sitemap')
        ->assertDontSee(config('vitrina.admin_path'));

    config(['vitrina.indexable' => true]);

    $this->get('/robots.txt')->assertSee('Sitemap: '.route('sitemap'), false)
        ->assertDontSee(config('vitrina.admin_path'));
});

test('no public file shadows the robots route', function () {
    expect(file_exists(public_path('robots.txt')))->toBeFalse();
});
