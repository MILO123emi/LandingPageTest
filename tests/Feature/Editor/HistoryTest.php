<?php

use App\Actions\Sites\SiteHistory;
use App\Enums\SectionType;
use App\Models\Category;
use App\Models\Section;
use App\Models\Site;
use App\Models\SiteRevision;
use App\Models\User;
use App\Support\CurrentSite;
use Illuminate\Foundation\Testing\TestCase;

beforeEach(function () {
    [$this->site, $this->other] = Site::factory()->count(2)->create();
    $this->site->update(['path' => 'demo-historial']);
    $this->owner = User::factory()->create(['name' => 'Doña Rosa']);
    $this->owner->sites()->attach($this->site);

    $this->hero = Section::factory()->for($this->site)->type(SectionType::Hero, ['title' => 'Hola'])->create(['position' => 1]);
    $this->about = Section::factory()->for($this->site)->type(SectionType::About, ['title' => 'Nosotros'])->create(['position' => 2]);
});

function owner(): TestCase
{
    return test()->actingAs(test()->owner);
}

function retitle(string $title): void
{
    $hero = test()->hero->fresh();
    $previous = ($hero->draft_content ?? $hero->content)['title'];

    owner()->patchJson(route('admin.editor.sections.update', [test()->site, $hero->id]), ['field' => 'title', 'value' => $title, 'previous' => $previous])->assertOk();
}

function publishPage(): void
{
    owner()->postJson(route('admin.editor.publish', test()->site))->assertOk();
}

/** @return list<int> */
function revisionIds(Site $site): array
{
    return SiteRevision::withoutGlobalScopes()->where('site_id', $site->id)->orderBy('id')->pluck('id')->all();
}

test('each publish keeps a version with what changed and who published it', function () {
    retitle('Primera');
    publishPage();
    retitle('Segunda');
    $this->site->refresh()->forceFill(['draft_theme' => ['palette' => 'bosque']])->save();
    publishPage();

    owner()->getJson(route('admin.editor.history', $this->site))
        ->assertOk()
        ->assertJsonCount(3, 'revisions')
        ->assertJsonPath('revisions.0.note', 'Portada, Diseño')
        ->assertJsonPath('revisions.0.by', 'Doña Rosa')
        ->assertJsonPath('revisions.0.live', true)
        ->assertJsonPath('revisions.1.note', 'Portada')
        ->assertJsonPath('revisions.1.live', false)
        ->assertJsonPath('revisions.1.when', fn (string $when) => str_starts_with($when, 'Hoy, '))
        ->assertJsonPath('revisions.2.note', 'Versión anterior');
});

test('the first publish also keeps the page customers saw before', function () {
    // Seeded and imported sites have no published_at, but customers already see their page.
    expect($this->site->published_at)->toBeNull();

    retitle('Nueva');
    publishPage();

    $revisions = SiteRevision::withoutGlobalScopes()->orderBy('id')->get();
    expect($revisions)->toHaveCount(2)
        ->and($revisions[0]->note)->toBeNull()
        ->and($revisions[0]->snapshot['sections'][0]['content']['title'])->toBe('Hola')
        ->and($revisions[1]->snapshot['sections'][0]['content']['title'])->toBe('Nueva');

    owner()->getJson(route('admin.editor.history', $this->site))->assertJsonPath('revisions.1.note', 'Versión anterior');
});

test('publishing only catalog changes keeps no new version', function () {
    $category = Category::factory()->for($this->site)->create();
    owner()->post(route('admin.products.store', $this->site), [
        'name' => 'Frijol rojo', 'category_id' => $category->id, 'is_visible' => true, 'is_available' => true, 'is_featured' => false,
    ])->assertSessionHasNoErrors();

    publishPage();

    expect(revisionIds($this->site))->toBe([]);
});

test('only the last 20 versions are kept', function () {
    app(CurrentSite::class)->set($this->site);

    foreach (range(1, 22) as $n) {
        $this->hero->update(['content' => ['title' => "Título {$n}"]]);
        SiteHistory::record($this->site, $this->owner, 'Portada');
    }

    $revisions = SiteRevision::withoutGlobalScopes()->orderBy('id')->get();
    expect($revisions)->toHaveCount(20)
        ->and($revisions->first()->snapshot['sections'][0]['content']['title'])->toBe('Título 3');
});

test('going back to a version loads it as a draft; customers see it after publishing', function () {
    retitle('Primera');
    publishPage();
    retitle('Segunda');
    owner()->patchJson(route('admin.editor.sections.visibility', [$this->site, $this->about->id]), ['visible' => false])->assertOk();
    publishPage();
    $first = revisionIds($this->site)[1]; // [0] is the page before the first publish.

    owner()->postJson(route('admin.editor.history.restore', [$this->site, $first]))
        ->assertOk()
        ->assertJsonPath('state.changes', ['Portada', 'Sobre la tienda']);

    auth()->logout();
    $this->get('/demo-historial')->assertSee('Segunda')->assertDontSee('Primera');

    owner()->get('/demo-historial?edit=1')->assertSee('Primera');
    publishPage();
    auth()->logout();
    $this->get('/demo-historial')->assertSee('Primera')->assertSee('Nosotros');
});

test('going back to the live version leaves nothing to publish', function () {
    retitle('Primera');
    publishPage();
    retitle('Borrador sin publicar');
    $live = max(revisionIds($this->site));

    owner()->postJson(route('admin.editor.history.restore', [$this->site, $live]))
        ->assertOk()
        ->assertJsonPath('state.count', 0);

    expect($this->hero->fresh()->draft_content)->toBeNull();
});

test('going back keeps the catalog drafts', function () {
    retitle('Primera');
    publishPage();
    $category = Category::factory()->for($this->site)->create(['published_at' => now()]);
    owner()->post(route('admin.products.store', $this->site), [
        'name' => 'Frijol rojo', 'category_id' => $category->id, 'is_visible' => true, 'is_available' => true, 'is_featured' => false,
    ])->assertSessionHasNoErrors();

    owner()->postJson(route('admin.editor.history.restore', [$this->site, max(revisionIds($this->site))]))
        ->assertOk()
        ->assertJsonPath('state.changes', ['1 producto']);
});

test('versions of another site cannot be listed or restored', function () {
    app(CurrentSite::class)->set($this->other);
    $foreign = SiteRevision::query()->create(['site_id' => $this->other->id, 'snapshot' => ['settings' => [], 'theme' => [], 'sections' => []]]);
    app(CurrentSite::class)->clear();

    owner()->postJson(route('admin.editor.history.restore', [$this->site, $foreign->id]))->assertNotFound();
    owner()->getJson(route('admin.editor.history', $this->site))->assertJsonCount(0, 'revisions');
    owner()->getJson(route('admin.editor.history', $this->other))->assertForbidden();
    owner()->postJson(route('admin.editor.history.restore', [$this->other, $foreign->id]))->assertForbidden();

    auth()->logout();
    $this->getJson(route('admin.editor.history', $this->site))->assertNotFound();
});
