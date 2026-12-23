<?php

use App\Models\Arrangement;
use App\Models\ArrangementWebsiteContent;
use App\Models\User;
use App\Models\WebsiteTaxonomyTerm;
use App\Services\WebsiteTaxonomy;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    $this->withoutVite();
    $this->user = User::factory()->create();
    $this->user->givePermissionTo([
        Permission::findOrCreate('pregled aranžmana', 'web'),
        Permission::findOrCreate('uređivanje aranžmana', 'web'),
    ]);
    $this->actingAs($this->user);
});

test('unused taxonomy terms can be created edited selected and deleted', function (string $field, string $path) {
    $this->get($path.'/dodaj')->assertOk()->assertInertia(fn (Assert $page) => $page->component('website/taxonomies/create'));
    $this->post($path, ['name' => 'Summer'])->assertRedirect($path);
    $term = WebsiteTaxonomyTerm::where('type', $field)->sole();
    expect(app(WebsiteTaxonomy::class)->options($field))->toBe(['Summer']);
    $this->get($path)->assertOk()->assertInertia(fn (Assert $page) => $page->component('website/taxonomies/index')->where('terms.0.name', 'Summer'));
    $this->get($path.'/'.$term->id.'/uredi')->assertOk()->assertInertia(fn (Assert $page) => $page->component('website/taxonomies/edit')->where('term.id', $term->id));
    $this->patch($path.'/'.$term->id, ['name' => 'Winter'])->assertRedirect($path);
    expect(app(WebsiteTaxonomy::class)->options($field))->toBe(['Winter']);
    $this->delete($path.'/'.$term->id)->assertRedirect($path);
    expect($term->fresh()->trashed())->toBeTrue()->and(app(WebsiteTaxonomy::class)->options($field))->toBe([]);
})->with([['categories', '/website/kategorije'], ['tags', '/website/tagovi']]);

test('renaming and deleting taxonomy terms preserves unrelated website data and updates existing references', function () {
    $arrangement = Arrangement::create([
        'sifra' => 'TAX-1', 'destinacija' => 'Sarajevo', 'naziv_putovanja' => 'Existing trip',
        'opis_putovanja' => 'Description', 'datum_polaska' => '2027-06-01',
        'datum_povratka' => '2027-06-03', 'trajanje_dana' => 3, 'tip_prevoza' => 'Bus', 'tip_smjestaja' => 'Hotel',
    ]);
    $content = $arrangement->websiteContent()->create([
        'title' => 'Public trip', 'slug' => 'public-trip', 'status' => 'published',
        'categories' => ['Summer', 'Europe'], 'tags' => ['Family'],
    ]);
    app(WebsiteTaxonomy::class)->register(['Summer', 'Europe'], ['Family'], $this->user->id);
    $term = WebsiteTaxonomyTerm::where('type', 'categories')->where('name', 'Summer')->sole();
    $this->patch('/website/kategorije/'.$term->id, ['name' => 'Winter'])->assertSessionHasNoErrors();
    expect($content->fresh()->categories)->toBe(['Winter', 'Europe'])->and($content->fresh()->tags)->toBe(['Family']);
    $this->delete('/website/kategorije/'.$term->id)->assertSessionHasNoErrors();
    expect($content->fresh()->categories)->toBe(['Europe'])->and($content->fresh()->status)->toBe('published')
        ->and($content->fresh()->title)->toBe('Public trip')->and(Arrangement::count())->toBe(1);
});

test('taxonomy validation prevents duplicate names invalid input and cross type access', function () {
    $this->post('/website/kategorije', ['name' => 'Summer'])->assertSessionHasNoErrors();
    $term = WebsiteTaxonomyTerm::sole();
    $this->post('/website/kategorije', ['name' => 'summer'])->assertSessionHasErrors('name');
    $this->post('/website/kategorije', ['name' => '  '])->assertSessionHasErrors('name');
    $this->post('/website/kategorije', ['name' => ['Invalid']])->assertSessionHasErrors('name');
    $this->post('/website/kategorije', ['name' => str_repeat('a', 101)])->assertSessionHasErrors('name');
    $this->get('/website/tagovi/'.$term->id.'/uredi')->assertNotFound();
    $this->patch('/website/tagovi/'.$term->id, ['name' => 'Changed'])->assertNotFound();
    $this->delete('/website/tagovi/'.$term->id)->assertNotFound();
});

test('taxonomy management follows existing arrangement permissions', function () {
    $this->post('/website/kategorije', ['name' => 'Summer'])->assertSessionHasNoErrors();
    $term = WebsiteTaxonomyTerm::sole();
    $viewer = User::factory()->create();
    $viewer->givePermissionTo(Permission::findOrCreate('pregled aranžmana', 'web'));
    $this->actingAs($viewer);
    $this->get('/website/kategorije')->assertOk()->assertInertia(fn (Assert $page) => $page->where('canManage', false));
    $this->post('/website/kategorije', ['name' => 'Winter'])->assertForbidden();
    $this->get('/website/kategorije/dodaj')->assertForbidden();
    $this->patch('/website/kategorije/'.$term->id, ['name' => 'Winter'])->assertForbidden();
    $this->delete('/website/kategorije/'.$term->id)->assertForbidden();
    $this->actingAs(User::factory()->create())->get('/website/kategorije')->assertForbidden();
});

test('registry preserves terms after their last website selection is removed', function () {
    app(WebsiteTaxonomy::class)->register(['Summer'], ['Family'], $this->user->id);
    app(WebsiteTaxonomy::class)->register([], [], $this->user->id);
    expect(app(WebsiteTaxonomy::class)->options('categories'))->toBe(['Summer'])
        ->and(app(WebsiteTaxonomy::class)->options('tags'))->toBe(['Family'])
        ->and(ArrangementWebsiteContent::count())->toBe(0);
});

test('recreating a deleted taxonomy name restores its original registry record', function () {
    $this->post('/website/kategorije', ['name' => 'Summer'])->assertSessionHasNoErrors();
    $term = WebsiteTaxonomyTerm::sole();
    $this->delete('/website/kategorije/'.$term->id)->assertSessionHasNoErrors();
    $this->post('/website/kategorije', ['name' => 'summer'])->assertSessionHasNoErrors();
    expect(WebsiteTaxonomyTerm::withTrashed()->count())->toBe(1)
        ->and($term->fresh()->trashed())->toBeFalse()
        ->and(app(WebsiteTaxonomy::class)->options('categories'))->toBe(['Summer']);
});

test('taxonomy migration imports existing names without changing website information or relationships', function () {
    $arrangement = Arrangement::create([
        'sifra' => 'LEGACY-1', 'destinacija' => 'Sarajevo', 'naziv_putovanja' => 'Legacy trip',
        'opis_putovanja' => 'Description', 'datum_polaska' => '2027-06-01',
        'datum_povratka' => '2027-06-03', 'trajanje_dana' => 3, 'tip_prevoza' => 'Bus', 'tip_smjestaja' => 'Hotel',
    ]);
    $content = $arrangement->websiteContent()->create([
        'title' => 'Existing public trip', 'slug' => 'existing-public-trip', 'status' => 'published',
        'categories' => ['Summer', 'Europe'], 'tags' => ['Family'],
        'created_by' => $this->user->id, 'updated_by' => $this->user->id,
    ]);
    $original = $content->fresh()->getAttributes();
    $migration = require database_path('migrations/2026_12_23_000000_create_website_taxonomy_terms_table.php');
    $migration->down();
    $migration->up();

    expect($content->fresh()->getAttributes())->toBe($original)
        ->and(app(WebsiteTaxonomy::class)->options('categories'))->toBe(['Europe', 'Summer'])
        ->and(app(WebsiteTaxonomy::class)->options('tags'))->toBe(['Family'])
        ->and(WebsiteTaxonomyTerm::count())->toBe(3)
        ->and(WebsiteTaxonomyTerm::where('name', 'Summer')->sole()->created_by)->toBe($this->user->id)
        ->and($content->fresh()->arrangement->id)->toBe($arrangement->id);
});
