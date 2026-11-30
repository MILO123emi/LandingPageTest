<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\Site;
use App\Models\User;

beforeEach(function () {
    $this->site = Site::factory()->create(['path' => 'demo-verde']);
    $this->admin = User::factory()->create();
    $this->admin->sites()->attach($this->site);
    $this->category = Category::factory()->for($this->site)->create(['name' => 'Granos', 'slug' => 'granos']);
});

function draftProduct(array $attributes = []): Product
{
    return Product::factory()->create(['category_id' => test()->category->id, ...$attributes]);
}

function storedProduct(int $id): ?Product
{
    return Product::withoutGlobalScopes()->find($id);
}

test('a new product is hidden from customers until it is published', function () {
    $this->actingAs($this->admin)->post(route('admin.products.store', $this->site), [
        'name' => 'Frijol rojo', 'category_id' => $this->category->id, 'is_visible' => true, 'is_available' => true, 'is_featured' => false,
    ])->assertSessionHasNoErrors();

    auth()->logout();
    $this->get('/demo-verde/catalogo')->assertOk()->assertDontSee('Frijol rojo');
    $this->get('/demo-verde/producto/frijol-rojo')->assertNotFound();

    $this->actingAs($this->admin)->post(route('admin.sites.publish', $this->site));
    auth()->logout();

    $this->get('/demo-verde/catalogo')->assertSee('Frijol rojo');
    $this->get('/demo-verde/producto/frijol-rojo')->assertOk();
});

test('customers see the published name until the change is published', function () {
    $product = draftProduct(['name' => 'Arroz blanco', 'slug' => 'arroz-blanco']);

    $this->actingAs($this->admin)->put(route('admin.products.update', [$this->site, $product->id]), [
        'name' => 'Arroz precocido', 'category_id' => $this->category->id, 'is_visible' => true, 'is_available' => true, 'is_featured' => false,
    ])->assertSessionHasNoErrors();

    $this->get('/demo-verde/catalogo')->assertSee('Arroz blanco')->assertDontSee('Arroz precocido');

    $this->post(route('admin.sites.publish', $this->site));

    $this->get('/demo-verde/catalogo')->assertSee('Arroz precocido')->assertDontSee('Arroz blanco');
    expect(storedProduct($product->id)->draft)->toBeNull();
});

test('changing a value back by hand leaves nothing to publish', function () {
    $product = draftProduct(['is_featured' => false]);

    $product->stage(['is_featured' => true]);
    expect($product->fresh()->draft)->toBe(['is_featured' => true]);

    $product->fresh()->stage(['is_featured' => false]);
    expect($product->fresh()->draft)->toBeNull();
});

test('only draftable columns reach the draft', function () {
    $product = draftProduct();

    $product->stage(['site_id' => 999, 'slug' => 'otro', 'published_at' => null, 'name' => 'Nuevo']);

    expect($product->fresh()->draft)->toBe(['name' => 'Nuevo'])
        ->and($product->fresh()->site_id)->toBe($this->site->id);
});

test('a copy with the draft applied cannot be saved', function () {
    $product = draftProduct();
    $product->stage(['name' => 'Nuevo']);

    expect(fn () => $product->fresh()->withDraft()->save())->toThrow(LogicException::class);
});

test('removing a published product waits for publish', function () {
    $product = draftProduct(['name' => 'Arroz blanco']);

    $this->actingAs($this->admin)->delete(route('admin.products.destroy', [$this->site, $product->id]));

    $this->get('/demo-verde/catalogo')->assertSee('Arroz blanco');
    $this->actingAs($this->admin)->get(route('admin.products.index', $this->site))
        ->assertInertia(fn ($page) => $page->where('products.total', 0)->where('hasChanges', true));

    $this->post(route('admin.sites.publish', $this->site));
    expect(storedProduct($product->id))->toBeNull();
});

test('discard drops changes, removals and new rows', function () {
    $changed = draftProduct(['name' => 'Arroz blanco']);
    $removed = draftProduct();
    $newCategory = Category::factory()->for($this->site)->unpublished()->create();
    $new = draftProduct(['category_id' => $newCategory->id, 'published_at' => null]);

    $changed->stage(['name' => 'Arroz precocido']);
    $removed->stageDelete();

    $this->actingAs($this->admin)->postJson(route('admin.editor.discard', $this->site))->assertOk();

    expect(storedProduct($changed->id)->draft)->toBeNull()
        ->and(storedProduct($removed->id)->draft_deleted)->toBeFalse()
        ->and(storedProduct($new->id))->toBeNull()
        ->and(Category::withoutGlobalScopes()->find($newCategory->id))->toBeNull();
});

test('a product moved to a new category is published with it', function () {
    $product = draftProduct(['name' => 'Avena', 'slug' => 'avena']);
    $cereal = Category::factory()->for($this->site)->unpublished()->create(['name' => 'Cereales', 'slug' => 'cereales']);

    $product->stage(['category_id' => $cereal->id]);
    $this->get('/demo-verde/catalogo/cereales')->assertNotFound();

    $this->actingAs($this->admin)->post(route('admin.sites.publish', $this->site));

    $this->get('/demo-verde/catalogo/cereales')->assertOk()->assertSee('Avena');
});

test('the editor state counts catalog changes in words', function () {
    draftProduct()->stage(['name' => 'Otro nombre']);
    draftProduct(['published_at' => null]);
    Category::factory()->for($this->site)->unpublished()->create();

    $this->actingAs($this->admin)->getJson(route('admin.editor.state', $this->site))
        ->assertOk()
        ->assertJsonPath('state.changes', ['2 productos', '1 categoría'])
        ->assertJsonPath('state.count', 2);
});

test('an admin cannot stage changes on another site', function () {
    $other = Site::factory()->create();
    $foreign = Product::factory()->create(['category_id' => Category::factory()->for($other)->create()->id]);

    $this->actingAs($this->admin)
        ->patch(route('admin.products.toggle', [$this->site, $foreign->id]), ['field' => 'is_visible', 'value' => false])
        ->assertNotFound();

    expect(storedProduct($foreign->id)->draft)->toBeNull();
});
