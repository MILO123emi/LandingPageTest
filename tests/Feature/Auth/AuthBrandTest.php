<?php

use App\Enums\SectionType;
use App\Models\Media;
use App\Models\Section;
use App\Models\Site;
use App\Models\User;
use App\Support\Brand;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;

function heroWithPhoto(Site $site, string $folder): Media
{
    $media = Media::factory()->for($site)->create(['path_original' => "sites/{$site->id}/media/{$folder}/original.webp"]);
    Section::factory()->for($site)->type(SectionType::Hero, ['title' => 'Hola', 'background_media_id' => $media->id])->create();

    return $media;
}

test('the sign-in screens show the hero photos of live shops only', function () {
    heroWithPhoto(Site::factory()->create(), 'publica');
    heroWithPhoto(Site::factory()->draft()->create(), 'borrador');

    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('authArt', 1)
            ->where('authArt.0.src', fn (string $src): bool => str_contains($src, '/publica/'))
            ->where('authArt.0.position', '50% 50%'));

    $this->get(route('password.recovery.create'))
        ->assertInertia(fn (Assert $page) => $page->has('authArt', 1));
});

test('a hero never shows a photo from another shop', function () {
    $site = Site::factory()->create();
    $other = Site::factory()->create();
    $foreign = Media::factory()->for($other)->create(['path_original' => 'sites/x/media/ajena/original.webp']);
    Section::factory()->for($site)->type(SectionType::Hero, ['title' => 'Hola', 'background_media_id' => $foreign->id])->create();

    $this->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page->has('authArt', 0));
});

test('the sign-in screens show at most four photos', function () {
    foreach (range(1, 5) as $i) {
        heroWithPhoto(Site::factory()->create(), "tienda-{$i}");
    }

    $this->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page->has('authArt', 4));
});

test('admin pages do not load the sign-in photos', function () {
    heroWithPhoto(Site::factory()->create(), 'publica');

    $this->actingAs(User::factory()->create())->get('/admin')
        ->assertInertia(fn (Assert $page) => $page->where('authArt', []));
});

test('the brand logo is used only when the private file exists', function () {
    $public = storage_path('framework/testing/brand-public');
    File::ensureDirectoryExists($public.'/brand');
    app()->usePublicPath($public);

    try {
        expect(Brand::logo())->toBeNull()
            ->and(Brand::favicon())->toBeNull();

        File::put($public.'/brand/logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');

        expect(Brand::logo())->toBe('/brand/logo.svg')
            ->and(Brand::favicon())->toBeNull();
    } finally {
        File::deleteDirectory($public);
    }
});
