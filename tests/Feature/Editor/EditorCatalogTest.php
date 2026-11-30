<?php

use App\Enums\SectionType;
use App\Models\Category;
use App\Models\Media;
use App\Models\Product;
use App\Models\Section;
use App\Models\Site;
use App\Models\User;

beforeEach(function () {
    $this->site = Site::factory()->create(['path' => 'demo-lugar']);
    $this->other = Site::factory()->create(['path' => 'demo-otra']);
    $this->owner = User::factory()->create();
    $this->owner->sites()->attach($this->site);
    $this->category = Category::factory()->for($this->site)->create(['name' => 'Granos', 'slug' => 'granos']);
});

function editorProduct(array $attributes = []): array
{
    return [
        'name' => 'Frijol rojo',
        'category_id' => test()->category->id,
        'description' => null,
        'price' => '45.50',
        'unit' => 'libra',
        'media_id' => null,
        'is_visible' => true,
        'is_available' => true,
        'is_featured' => false,
        ...$attributes,
    ];
}

test('the owner adds a product in place and customers see it only after publishing', function () {
    $this->actingAs($this->owner)
        ->postJson(route('admin.editor.products.store', $this->site), editorProduct())
        ->assertCreated()
        ->assertJsonPath('state.count', 1);

    $product = Product::withoutGlobalScopes()->where('name', 'Frijol rojo')->firstOrFail();
    expect($product->published_at)->toBeNull()
        ->and($product->site_id)->toBe($this->site->id)
        ->and($product->slug)->toBe('frijol-rojo');

    auth()->logout();
    $this->get('/demo-lugar/catalogo')->assertDontSee('Frijol rojo');
});

test('a change to a published product waits in the draft', function () {
    $product = Product::factory()->create(['category_id' => $this->category->id, 'name' => 'Arroz blanco']);

    $this->actingAs($this->owner)
        ->putJson(route('admin.editor.products.update', [$this->site, $product->id]), editorProduct(['name' => 'Arroz precocido']))
        ->assertOk();

    expect($product->fresh()->name)->toBe('Arroz blanco')
        ->and($product->fresh()->draft['name'])->toBe('Arroz precocido');

    $this->get('/demo-lugar/catalogo?edit=1')->assertSee('Arroz precocido')->assertSee('Cambios sin publicar');

    auth()->logout();
    $this->get('/demo-lugar/catalogo')->assertSee('Arroz blanco')->assertDontSee('Arroz precocido');
});

test('the product photo must come from the same store', function () {
    $foreign = Media::factory()->for($this->other)->create();
    $own = Media::factory()->for($this->site)->create();

    $this->actingAs($this->owner)
        ->postJson(route('admin.editor.products.store', $this->site), editorProduct(['media_id' => $foreign->id]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('media_id');

    $this->postJson(route('admin.editor.products.store', $this->site), editorProduct(['media_id' => $own->id]))
        ->assertCreated();
});

test('validation errors come back per field in Spanish', function () {
    $this->actingAs($this->owner)
        ->postJson(route('admin.editor.products.store', $this->site), editorProduct(['name' => '', 'price' => 'diez']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'price'])
        ->assertJsonPath('errors.name.0', 'Escribí el nombre del producto.');
});

test('another store cannot be changed, not even through its own route', function () {
    $foreignCategory = Category::factory()->for($this->other)->create();
    $foreignProduct = Product::factory()->create(['category_id' => $foreignCategory->id, 'name' => 'Ajeno']);

    $this->actingAs($this->owner)
        ->putJson(route('admin.editor.products.update', [$this->other, $foreignProduct->id]), editorProduct())
        ->assertForbidden();

    $this->putJson(route('admin.editor.products.update', [$this->site, $foreignProduct->id]), editorProduct())
        ->assertNotFound();

    $this->postJson(route('admin.editor.products.store', $this->site), editorProduct(['category_id' => $foreignCategory->id]))
        ->assertJsonValidationErrors('category_id');

    expect($foreignProduct->fresh()->draft)->toBeNull();
});

test('a removed product stays live until publishing', function () {
    $product = Product::factory()->create(['category_id' => $this->category->id, 'name' => 'Lenteja']);

    $this->actingAs($this->owner)
        ->deleteJson(route('admin.editor.products.destroy', [$this->site, $product->id]))
        ->assertOk();

    expect($product->fresh()->draft_deleted)->toBeTrue();
    $this->get('/demo-lugar/catalogo?edit=1')->assertDontSee('Lenteja');

    auth()->logout();
    $this->get('/demo-lugar/catalogo')->assertSee('Lenteja');
});

test('products move inside their category', function () {
    $first = Product::factory()->create(['category_id' => $this->category->id, 'name' => 'Primero', 'position' => 1]);
    $second = Product::factory()->create(['category_id' => $this->category->id, 'name' => 'Segundo', 'position' => 2]);

    $this->actingAs($this->owner)
        ->postJson(route('admin.editor.products.move', [$this->site, $second->id]), ['direction' => 'up'])
        ->assertOk();

    expect($second->fresh()->withDraft()->position)->toBe(1)
        ->and($first->fresh()->withDraft()->position)->toBe(2);
});

test('a new category opens its own catalog page in edit mode', function () {
    $this->actingAs($this->owner)
        ->postJson(route('admin.editor.categories.store', $this->site), ['name' => 'Lácteos', 'is_visible' => true])
        ->assertCreated()
        ->assertJsonPath('url', route('site.catalog.category', ['demo-lugar', 'lacteos']).'?edit=1');

    $this->get('/demo-lugar/catalogo/lacteos?edit=1')->assertOk()->assertSee('Nueva · sin publicar');

    auth()->logout();
    $this->get('/demo-lugar/catalogo/lacteos')->assertNotFound();
});

test('a category with products cannot be removed', function () {
    Product::factory()->create(['category_id' => $this->category->id]);

    $this->actingAs($this->owner)
        ->deleteJson(route('admin.editor.categories.destroy', [$this->site, $this->category->id]))
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Esta categoría todavía tiene productos. Pasalos a otra categoría o quitalos primero.');

    expect($this->category->fresh()->draft_deleted)->toBeFalse();
});

test('an empty category is removed and the editor goes back to the catalog', function () {
    $this->actingAs($this->owner)
        ->deleteJson(route('admin.editor.categories.destroy', [$this->site, $this->category->id]))
        ->assertOk()
        ->assertJsonPath('url', route('site.catalog', 'demo-lugar').'?edit=1');

    expect($this->category->fresh()->draft_deleted)->toBeTrue();
});

test('the catalog in edit mode shows the draft, hidden products included', function () {
    Product::factory()->create(['category_id' => $this->category->id, 'name' => 'Visible']);
    Product::factory()->create(['category_id' => $this->category->id, 'name' => 'Escondido', 'is_visible' => false]);
    Product::factory()->create(['category_id' => $this->category->id, 'name' => 'Borrador', 'published_at' => null]);

    $this->actingAs($this->owner)->get('/demo-lugar/catalogo?edit=1')->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertSee(['Visible', 'Escondido', 'Borrador', 'Oculto para clientes', 'Nuevo · sin publicar', 'Agregar producto'])
        ->assertSee('vx-config', false)
        ->assertSee('data-vx-product', false);
});

test('a guest asking for the catalog in edit mode gets the published catalog', function () {
    Product::factory()->create(['category_id' => $this->category->id, 'name' => 'Visible']);
    Product::factory()->create(['category_id' => $this->category->id, 'name' => 'Borrador', 'published_at' => null]);

    $this->get('/demo-lugar/catalogo?edit=1')->assertOk()
        ->assertSee('Visible')
        ->assertDontSee('Borrador')
        ->assertDontSee('vx-config', false)
        ->assertDontSee('data-vx-product', false);
});

test('the featured list in edit mode shows draft featured products', function () {
    Section::factory()->for($this->site)->type(SectionType::FeaturedProducts, ['title' => 'Destacados'])->create(['position' => 1]);
    Product::factory()->create(['category_id' => $this->category->id, 'name' => 'Nuevo destacado', 'is_featured' => true, 'published_at' => null]);

    $this->actingAs($this->owner)->get('/demo-lugar?edit=1')->assertOk()
        ->assertSee('Nuevo destacado')
        ->assertSee('Agregar producto destacado');

    auth()->logout();
    $this->get('/demo-lugar')->assertDontSee('Nuevo destacado');
});
