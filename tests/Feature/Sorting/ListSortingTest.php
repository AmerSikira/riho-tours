<?php

use App\Models\Arrangement;
use App\Models\ArrangementPackage;
use App\Models\Client;
use App\Models\Reservation;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use App\Models\WebReservation;
use Database\Seeders\RolesSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->withoutVite();
    $this->seed(RolesSeeder::class);
    $admin = User::factory()->create();
    $admin->assignRole('admin');
    $this->actingAs($admin);

    $trip = Arrangement::create([
        'sifra' => 'SORT-BASE', 'naziv_putovanja' => 'Base trip', 'destinacija' => 'Sarajevo',
        'datum_polaska' => '2027-06-01', 'datum_povratka' => '2027-06-03',
        'trajanje_dana' => 3, 'tip_prevoza' => 'Bus', 'tip_smjestaja' => 'Hotel', 'opis_putovanja' => 'Description',
    ]);
    $this->trip = $trip;
});

// Reverse alphabetical and creation order to distinguish the two ordering modes.
test('lists sort all matching records before pagination and reject unsupported sort columns', function (string $path, string $prop, string $model, string $column, array $attributes) {
    $attributes = array_map(fn ($value) => $value === '@trip' ? $this->trip->id : $value, $attributes);
    $older = $model::create([...$attributes, $column => 'Sort Alpha']);
    $older->forceFill(['created_at' => now()->subDays(2)])->save();
    if ($model === Arrangement::class) {
        $attributes['sifra'] = 'SORT-SECOND';
    }
    if ($model === User::class) {
        $attributes['email'] = 'sort-second@example.com';
    }
    $newer = $model::create([...$attributes, $column => 'Sort Zulu']);
    $newer->forceFill(['created_at' => now()->subDay()])->save();
    $dataPath = $prop === 'roles' ? $prop : $prop.'.data';

    foreach ([
        [[], 'Sort Zulu', 'created_at', 'desc'],
        [['sort_by' => 'created_at', 'sort_direction' => 'asc'], 'Sort Alpha', 'created_at', 'asc'],
        [['sort_by' => $column, 'sort_direction' => 'asc'], 'Sort Alpha', $column, 'asc'],
        [['sort_by' => $column, 'sort_direction' => 'desc'], 'Sort Zulu', $column, 'desc'],
        [['sort_by' => 'invalid SQL', 'sort_direction' => 'invalid'], 'Sort Zulu', 'created_at', 'desc'],
    ] as [$query, $first, $sortBy, $direction]) {
        $this->get($path.'?'.http_build_query(['pretraga' => 'Sort ', ...$query]))
            ->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where($dataPath.'.0.'.$column, $first)
            ->where('filters.sort_by', $sortBy)
            ->where('filters.sort_direction', $direction));
    }
})->with([
    'arrangements' => ['/aranzmani', 'aranzmani', Arrangement::class, 'naziv_putovanja', ['sifra' => 'SORT-ITEM', 'destinacija' => 'Test', 'datum_polaska' => '2027-07-01', 'datum_povratka' => '2027-07-03', 'trajanje_dana' => 3, 'tip_prevoza' => 'Bus', 'tip_smjestaja' => 'Hotel', 'opis_putovanja' => 'Description']],
    'users' => ['/korisnici', 'users', User::class, 'name', ['email' => 'sort@example.com', 'password' => 'password']],
    'clients' => ['/klijenti', 'klijenti', Client::class, 'prezime', ['ime' => 'Test', 'broj_dokumenta' => 'document', 'datum_rodjenja' => '1990-01-01', 'adresa' => 'Address', 'broj_telefona' => '123']],
    'suppliers' => ['/dobavljaci', 'dobavljaci', Supplier::class, 'company_name', []],
    'roles' => ['/uloge', 'roles', Role::class, 'name', ['guard_name' => 'web']],
    'packages' => ['/paketi', 'paketi', ArrangementPackage::class, 'naziv', ['aranzman_id' => '@trip']],
    'web reservations' => ['/web-rezervacije', 'web_reservations', WebReservation::class, 'ime', []],
]);

test('reservations default to creation date and support oldest first', function () {
    $newer = Reservation::create(['aranzman_id' => $this->trip->id, 'ime_prezime' => 'Newer']);
    $older = Reservation::create(['aranzman_id' => $this->trip->id, 'ime_prezime' => 'Older']);
    $older->forceFill(['created_at' => now()->subDays(2)])->save();

    $this->get('/rezervacije')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('rezervacije.data.0.id', $newer->id));
    $this->get('/rezervacije?sort_by=created_at&sort_direction=asc')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('rezervacije.data.0.id', $older->id));
});

test('sorting stays consistent across filtered pagination', function () {
    for ($index = 0; $index < 18; $index++) {
        User::factory()->create(['name' => sprintf('Paging %02d', $index)]);
    }
    User::factory()->create(['name' => 'Unrelated']);

    $this->get('/korisnici?pretraga=Paging&sort_by=name&sort_direction=asc&page=2')
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('users.total', 18)
        ->where('users.data.0.name', 'Paging 15')
        ->where('users.current_page', 2)
        ->where('filters.sort_by', 'name')
        ->where('filters.sort_direction', 'asc'));
});

test('grouped packages use the latest creation date within each package name', function () {
    $old = ArrangementPackage::create(['aranzman_id' => $this->trip->id, 'naziv' => 'Repeated']);
    $old->forceFill(['created_at' => now()->subDays(3)])->save();
    $other = ArrangementPackage::create(['aranzman_id' => $this->trip->id, 'naziv' => 'Other']);
    $other->forceFill(['created_at' => now()->subDays(2)])->save();
    ArrangementPackage::create(['aranzman_id' => $this->trip->id, 'naziv' => 'Repeated']);

    $this->get('/paketi')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('paketi.data', 2)->where('paketi.data.0.naziv', 'Repeated'));
});

test('arrangement packages sort newest first or by price', function () {
    $old = ArrangementPackage::create(['aranzman_id' => $this->trip->id, 'naziv' => 'Older', 'cijena' => 200]);
    $old->forceFill(['created_at' => now()->subDays(2)])->save();
    $new = ArrangementPackage::create(['aranzman_id' => $this->trip->id, 'naziv' => 'Newer', 'cijena' => 100]);
    $url = '/aranzmani/'.$this->trip->id.'/paketi';
    $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->where('paketi.0.id', $new->id));
    $this->get($url.'?sort_by=cijena&sort_direction=desc')->assertOk()->assertInertia(fn (Assert $page) => $page->where('paketi.0.id', $old->id));
});
