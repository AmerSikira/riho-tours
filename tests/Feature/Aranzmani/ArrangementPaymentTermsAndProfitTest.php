<?php

use App\Models\Arrangement;
use App\Models\ArrangementPackage;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->seed(RolesSeeder::class);
    $user = User::factory()->create();
    $user->assignRole('admin');
    $this->actingAs($user);
    Storage::fake('public');
});

function arrangementProfitPayload(bool $subagent = true): array
{
    return [
        'sifra' => 'TERMS-PROFIT', 'naziv_putovanja' => 'Payment terms trip', 'destinacija' => 'Sarajevo',
        'opis_putovanja' => 'Test trip', 'tip_prevoza' => 'Bus', 'tip_smjestaja' => 'Hotel',
        'datum_polaska' => '2027-01-20', 'datum_povratka' => '2027-01-25',
        'subagentski_aranzman' => $subagent ? '1' : '0',
        'proforma_payment_days' => '3', 'full_payment_days_before_departure' => '7',
        'paketi' => [[
            'naziv' => 'Standard', 'cijena' => '1000.00', 'commission_percent' => '150.50',
            'smjestaj_trosak' => '150.50', 'transport_trosak' => '0',
            'fakultativne_stvari_trosak' => '0', 'ostalo_trosak' => '0', 'is_active' => '1',
        ]],
    ];
}

test('arrangement payment terms survive creation and multipart edits with package values above one hundred', function (bool $subagent): void {
    $payload = arrangementProfitPayload($subagent);
    $this->post('/aranzmani', $payload)->assertSessionHasNoErrors()->assertRedirect();
    $arrangement = Arrangement::where('sifra', $payload['sifra'])->firstOrFail();
    expect($arrangement->proforma_payment_days)->toBe(3)
        ->and($arrangement->full_payment_days_before_departure)->toBe(7);

    // The edit form also submits commission_percent for ordinary package costs.
    $payload['paketi'][0]['id'] = $arrangement->packages()->firstOrFail()->id;
    $payload['proforma_payment_days'] = '5';
    $payload['full_payment_days_before_departure'] = '10';
    $payload['nove_slike'] = [UploadedFile::fake()->image('cover.jpg')];
    $this->post('/aranzmani/'.$arrangement->id, ['_method' => 'PATCH', ...$payload])
        ->assertSessionHasNoErrors()->assertRedirect();

    $arrangement->refresh();
    expect($arrangement->proforma_payment_days)->toBe(5)
        ->and($arrangement->full_payment_days_before_departure)->toBe(10)
        ->and((float) $arrangement->packages()->firstOrFail()->smjestaj_trosak)->toBe(150.5)
        ->and($arrangement->images()->count())->toBe(1);
    $this->get(route('aranzmani.edit', $arrangement))->assertInertia(fn (Assert $page) => $page
        ->where('aranzman.proforma_payment_days', 5)
        ->where('aranzman.full_payment_days_before_departure', 10));

    $payload['proforma_payment_days'] = '';
    $payload['full_payment_days_before_departure'] = '';
    unset($payload['nove_slike']);
    $this->post('/aranzmani/'.$arrangement->id, ['_method' => 'PATCH', ...$payload])
        ->assertSessionHasNoErrors()->assertRedirect();
    expect($arrangement->fresh()->proforma_payment_days)->toBeNull()
        ->and($arrangement->fresh()->full_payment_days_before_departure)->toBeNull();
})->with(['subagent' => true, 'ordinary' => false]);

test('standalone subagent packages accept profit above one hundred on create and edit', function (): void {
    $payload = arrangementProfitPayload();
    $arrangement = Arrangement::create([
        ...collect($payload)->except('paketi')->all(), 'trajanje_dana' => 6,
    ]);
    $packagePayload = $payload['paketi'][0];
    $this->post('/aranzmani/'.$arrangement->id.'/paketi', $packagePayload)
        ->assertSessionHasNoErrors()->assertRedirect();
    $package = $arrangement->packages()->firstOrFail();
    expect((float) $package->smjestaj_trosak)->toBe(150.5);

    $this->patch('/aranzmani/'.$arrangement->id.'/paketi/'.$package->id, [
        ...$packagePayload, 'commission_percent' => '250.25',
    ])->assertSessionHasNoErrors()->assertRedirect();
    expect((float) $package->fresh()->smjestaj_trosak)->toBe(250.25);
});

test('negative subagent profit remains invalid', function (): void {
    $payload = arrangementProfitPayload();
    $payload['paketi'][0]['commission_percent'] = '-1';
    $this->post('/aranzmani', $payload)->assertSessionHasErrors('paketi.0.commission_percent');

    $arrangement = Arrangement::create([
        ...collect($payload)->except('paketi')->all(), 'trajanje_dana' => 6,
    ]);
    $package = ArrangementPackage::create([
        'aranzman_id' => $arrangement->id, 'naziv' => 'Standard', 'cijena' => '1000', 'smjestaj_trosak' => '150.50',
    ]);
    $this->patch('/aranzmani/'.$arrangement->id.'/paketi/'.$package->id, $payload['paketi'][0])
        ->assertSessionHasErrors('commission_percent');
    expect((float) $package->fresh()->smjestaj_trosak)->toBe(150.5);
});
