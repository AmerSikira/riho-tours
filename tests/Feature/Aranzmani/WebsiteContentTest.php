<?php

use App\Models\Arrangement;
use App\Models\ArrangementWebsiteContent;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    $this->withoutVite();
    $this->user = User::factory()->create();
    $this->user->givePermissionTo(Permission::findOrCreate('uređivanje aranžmana', 'web'));
    $this->actingAs($this->user);
    Storage::fake('public');
    $this->arrangement = Arrangement::create([
        'sifra' => 'WEB-1', 'destinacija' => 'Sarajevo', 'naziv_putovanja' => 'Website trip',
        'opis_putovanja' => 'Operational description', 'datum_polaska' => '2027-06-01',
        'datum_povratka' => '2027-06-03', 'trajanje_dana' => 3, 'tip_prevoza' => 'Bus', 'tip_smjestaja' => 'Hotel',
    ]);
    $this->url = '/aranzmani/'.$this->arrangement->id.'/website-informacije';
});

function websitePayload(array $overrides = []): array
{
    return [...[
        'title' => 'A public trip', 'slug' => 'a-public-trip', 'status' => 'draft',
        'short_description' => '<p><strong>Short</strong></p>', 'long_description' => '<h2>Details</h2>',
        'itinerary' => [['title' => 'Arrival', 'description' => '<p>Day one</p>'], ['title' => 'Return', 'description' => '<p>Day two</p>']],
        'included_items' => ['<p>Hotel</p>'], 'excluded_items' => ['<p>Lunch</p>'], 'excursions' => ['<p>City tour</p>'],
        'categories' => ['Europe', 'Summer'], 'tags' => ['Family', 'Bus'], 'kept_gallery' => [],
    ], ...$overrides];
}

test('website content saves separately and supports publishing and returning to draft', function () {
    $this->post($this->url, websitePayload())->assertSessionHasNoErrors();
    $content = $this->arrangement->fresh()->websiteContent;
    expect($content)->toBeInstanceOf(ArrangementWebsiteContent::class)
        ->and($content->status)->toBe('draft')
        ->and($content->categories)->toBe(['Europe', 'Summer'])
        ->and($content->itinerary[1]['title'])->toBe('Return')
        ->and($content->created_by)->toBe($this->user->id)
        ->and($this->arrangement->fresh()->opis_putovanja)->toBe('Operational description');
    $this->post($this->url, websitePayload(['status' => 'published']))->assertSessionHasNoErrors();
    expect($content->fresh()->status)->toBe('published');
    $this->post($this->url, websitePayload(['status' => 'draft', 'itinerary' => [], 'categories' => []]))->assertSessionHasNoErrors();
    expect($content->fresh()->status)->toBe('draft')->and($content->fresh()->itinerary)->toBe([])->and($content->fresh()->categories)->toBe([]);
    expect(ArrangementWebsiteContent::count())->toBe(1);
});

test('website module lists only configured arrangements and removes website data from operational editor', function () {
    $this->user->givePermissionTo(Permission::findOrCreate('pregled aranžmana', 'web'));
    $this->get('/website/aranzmani')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('website/arrangements/index')->has('arrangements.data', 0));
    $this->get('/website/aranzmani/dodaj')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('website/arrangements/create')->where('aranzman', null));
    $this->get('/aranzmani/'.$this->arrangement->id.'/uredi')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('arrangements/edit')->missing('websiteContent')->missing('websiteCategories')->missing('websiteTags'));
    $this->post($this->url, websitePayload())->assertSessionHasNoErrors()
        ->assertRedirect('/website/aranzmani/'.$this->arrangement->id.'/uredi');
    $this->get('/website/aranzmani')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('arrangements.data', 1)->where('arrangements.data.0.arrangement.id', $this->arrangement->id));
    expect(Arrangement::count())->toBe(1);
});

test('media can be uploaded retained replaced and removed', function () {
    $this->post($this->url, websitePayload([
        'main_image_upload' => UploadedFile::fake()->image('main.jpg'),
        'gallery_uploads' => [UploadedFile::fake()->image('gallery.png')],
    ]))->assertSessionHasNoErrors();
    $content = $this->arrangement->fresh()->websiteContent;
    $main = $content->main_image;
    $gallery = $content->gallery[0]['path'];
    Storage::disk('public')->assertExists([$main, $gallery]);
    $this->post($this->url, websitePayload(['kept_gallery' => [$gallery]]))->assertSessionHasNoErrors();
    Storage::disk('public')->assertExists([$main, $gallery]);
    $this->post($this->url, websitePayload(['main_image_upload' => UploadedFile::fake()->image('replacement.jpg')]))->assertSessionHasNoErrors();
    Storage::disk('public')->assertMissing([$main, $gallery]);
    $replacement = $content->fresh()->main_image;
    $this->post($this->url, websitePayload(['remove_main_image' => true]))->assertSessionHasNoErrors();
    Storage::disk('public')->assertMissing($replacement);
    expect($content->fresh()->main_image)->toBeNull()->and($content->fresh()->gallery)->toBe([]);
});

test('invalid slugs duplicate slugs foreign media and unsupported files are rejected', function () {
    $this->post($this->url, websitePayload())->assertSessionHasNoErrors();
    $second = $this->arrangement->replicate();
    $second->sifra = 'WEB-2';
    $second->save();
    $this->post('/aranzmani/'.$second->id.'/website-informacije', websitePayload())->assertSessionHasErrors('slug');
    $this->post($this->url, websitePayload(['slug' => '../invalid', 'kept_gallery' => ['other/path.jpg'], 'gallery_uploads' => [UploadedFile::fake()->create('bad.svg', 1, 'image/svg+xml')]]))
        ->assertSessionHasErrors(['slug', 'kept_gallery.0', 'gallery_uploads.0']);
});

test('rich text keeps formatting and removes executable attributes', function () {
    $this->post($this->url, websitePayload(['long_description' => '<p onclick="alert(1)"><strong>Safe</strong><img src=x onerror=alert(1)></p>']))->assertSessionHasNoErrors();
    expect($this->arrangement->fresh()->websiteContent->long_description)->toBe('<p><strong>Safe</strong></p>');
});

test('draft content is hidden from API while published content includes media and sections', function () {
    $this->user->forceFill(['api_token_hash' => hash('sha256', 'website-token'), 'api_allowed_domains' => ['website.example.com']])->save();
    $headers = ['Authorization' => 'Bearer website-token', 'X-Plugin-Domain' => 'website.example.com'];
    $this->post($this->url, websitePayload())->assertSessionHasNoErrors();
    $this->getJson('/api/v1/arrangements/'.$this->arrangement->id, $headers)->assertOk()->assertJsonPath('website_content', null);
    $this->post($this->url, websitePayload(['status' => 'published']))->assertSessionHasNoErrors();
    $this->getJson('/api/v1/arrangements/'.$this->arrangement->id, $headers)->assertOk()->assertJsonPath('website_content.categories.1', 'Summer');
    $this->getJson('/api/v1/arrangements', $headers)->assertOk()->assertJsonPath('data.0.website_content.slug', 'a-public-trip');
});

test('users without arrangement editing permission cannot edit website content', function () {
    $this->actingAs(User::factory()->create());
    $this->post($this->url, websitePayload())->assertForbidden();
});

test('dedicated website editor loads all existing website fields', function () {
    $editUrl = '/website/aranzmani/'.$this->arrangement->id.'/uredi';
    $this->post($this->url, websitePayload(['status' => 'published']))
        ->assertSessionHasNoErrors()->assertRedirect($editUrl);
    $this->get($editUrl)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('website/arrangements/edit')
        ->where('aranzman.id', $this->arrangement->id)
        ->where('websiteContent.title', 'A public trip')
        ->where('websiteContent.status', 'published')
        ->where('websiteContent.itinerary.0.title', 'Arrival')
        ->where('websiteCategories', ['Europe', 'Summer'])
        ->where('websiteTags', ['Bus', 'Family']));
    $this->post($this->url, websitePayload(['title' => 'Updated website', 'status' => 'draft']))
        ->assertSessionHasNoErrors()->assertRedirect($editUrl);
    expect($this->arrangement->fresh()->websiteContent->title)->toBe('Updated website')
        ->and($this->arrangement->fresh()->opis_putovanja)->toBe('Operational description');
});

test('autocomplete searches operational arrangements and marks existing website entries', function () {
    $this->getJson('/website/aranzmani/pretraga?q=Website')->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->arrangement->id)
        ->assertJsonPath('data.0.has_website_content', false);
    $this->post($this->url, websitePayload())->assertSessionHasNoErrors();
    $this->getJson('/website/aranzmani/pretraga?q=WEB-1')->assertOk()
        ->assertJsonPath('data.0.has_website_content', true);
    $this->getJson('/website/aranzmani/pretraga?q=missing')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/website/aranzmani/pretraga')->assertOk()->assertJsonCount(0, 'data');
    $this->arrangement->delete();
    $this->getJson('/website/aranzmani/pretraga?q=Website')->assertOk()->assertJsonCount(0, 'data');
});

test('website entries can be relinked without losing content or media or creating operational arrangements', function () {
    $this->post($this->url, websitePayload([
        'main_image_upload' => UploadedFile::fake()->image('main.jpg'),
        'gallery_uploads' => [UploadedFile::fake()->image('gallery.jpg')],
    ]))->assertSessionHasNoErrors();
    $content = $this->arrangement->fresh()->websiteContent;
    $second = $this->arrangement->replicate();
    $second->sifra = 'WEB-2';
    $second->save();
    $this->post($this->url, websitePayload([
        'arrangement_id' => $second->id, 'kept_gallery' => [$content->gallery[0]['path']],
    ]))->assertSessionHasNoErrors()->assertRedirect('/website/aranzmani/'.$second->id.'/uredi');
    expect($this->arrangement->fresh()->websiteContent)->toBeNull()
        ->and($second->fresh()->websiteContent->id)->toBe($content->id)
        ->and(Arrangement::count())->toBe(2)
        ->and(ArrangementWebsiteContent::count())->toBe(1);
    Storage::disk('public')->assertExists([$content->main_image, $content->gallery[0]['path']]);
    $this->post($this->url, websitePayload(['slug' => 'second-entry']))->assertSessionHasNoErrors();
    $this->post($this->url, websitePayload(['slug' => 'second-entry', 'arrangement_id' => $second->id]))
        ->assertSessionHasErrors('arrangement_id');
    $second->delete();
    $this->post($this->url, websitePayload(['slug' => 'second-entry', 'arrangement_id' => $second->id]))
        ->assertSessionHasErrors('arrangement_id');
});

test('website module enforces existing arrangement permissions', function () {
    $this->actingAs(User::factory()->create());
    foreach (['/website/aranzmani', '/website/aranzmani/dodaj', '/website/aranzmani/pretraga?q=Website', '/website/aranzmani/'.$this->arrangement->id.'/uredi'] as $url) {
        $this->get($url)->assertForbidden();
    }
});
