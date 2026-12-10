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
    $this->url = '/website/aranzmani/'.$this->arrangement->id;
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

test('website search and editor attach content to the selected existing arrangement', function () {
    $this->getJson('/website/aranzmani/pretraga?q=WEB-1')->assertOk()->assertJsonPath('0.id', $this->arrangement->id);
    $this->get($this->url.'/uredi')->assertRedirect('/aranzmani/'.$this->arrangement->id.'/uredi#website-informacije');
    $this->get('/aranzmani/'.$this->arrangement->id.'/uredi')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('arrangements/edit')->where('aranzman.id', $this->arrangement->id)
        ->where('websiteContent', null)->has('websiteCategories')->has('websiteTags'));
    $this->get('/website/aranzmani/dodaj')->assertOk();
    $this->get('/website/aranzmani')->assertOk();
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
    $this->post('/website/aranzmani/'.$second->id, websitePayload())->assertSessionHasErrors('slug');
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
    $this->get($this->url.'/uredi')->assertForbidden();
    $this->post($this->url, websitePayload())->assertForbidden();
    $this->getJson('/website/aranzmani/pretraga?q=WEB')->assertForbidden();
});

test('arrangement editor loads saved website fields and saves them without leaving the arrangement', function () {
    $editUrl = '/aranzmani/'.$this->arrangement->id.'/uredi';
    $this->from($editUrl)->post($this->url, websitePayload(['status' => 'published']))
        ->assertSessionHasNoErrors()->assertRedirect($editUrl);
    $this->get($editUrl)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('arrangements/edit')
        ->where('websiteContent.title', 'A public trip')
        ->where('websiteContent.status', 'published')
        ->where('websiteContent.itinerary.0.title', 'Arrival')
        ->where('websiteCategories', ['Europe', 'Summer'])
        ->where('websiteTags', ['Bus', 'Family']));
    $this->from($editUrl)->post($this->url, websitePayload(['title' => 'Updated inline', 'status' => 'draft']))
        ->assertSessionHasNoErrors()->assertRedirect($editUrl);
    expect($this->arrangement->fresh()->websiteContent->title)->toBe('Updated inline')
        ->and($this->arrangement->fresh()->websiteContent->status)->toBe('draft')
        ->and($this->arrangement->fresh()->opis_putovanja)->toBe('Operational description');
});
