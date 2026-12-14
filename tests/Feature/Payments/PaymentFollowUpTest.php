<?php

use App\Models\Arrangement;
use App\Models\ArrangementPackage;
use App\Models\Client;
use App\Models\Reservation;
use App\Models\ReservationClient;
use App\Models\User;
use App\Services\Payments\PaymentFollowUpService;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-23 12:00:00', 'Europe/Sarajevo'));
    $this->seed(RolesSeeder::class);
    $user = User::factory()->create();
    $user->assignRole('admin');
    $this->actingAs($user);
    $this->payments = app(PaymentFollowUpService::class);
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

function paymentFollowUpReservation(array $terms = [], array $payments = []): Reservation
{
    $arrangement = Arrangement::create([
        'sifra' => fake()->unique()->bothify('PAY-#####'),
        'destinacija' => 'Sarajevo',
        'naziv_putovanja' => 'Winter trip',
        'opis_putovanja' => '',
        'datum_polaska' => '2026-12-30',
        'datum_povratka' => '2027-01-02',
        'trajanje_dana' => 4,
        'tip_prevoza' => 'Bus',
        'tip_smjestaja' => 'Hotel',
        ...$terms,
    ]);
    $package = ArrangementPackage::create([
        'aranzman_id' => $arrangement->id,
        'naziv' => 'Standard',
        'cijena' => '1000.00',
        'is_active' => true,
    ]);
    $reservation = Reservation::create([
        'aranzman_id' => $arrangement->id,
        'ime_prezime' => 'Fallback passenger',
        'broj_putnika' => 1,
        'status' => 'potvrdjena',
        'placanje' => 'na_rate',
        'broj_rata' => 2,
        'rate' => $payments ?: [
            ['datum_predracuna' => '2026-12-01', 'iznos_predracuna' => '500.00', 'datum_uplate' => '2026-12-05', 'iznos_uplate' => '200.00'],
            ['datum_predracuna' => '2026-12-02', 'iznos_predracuna' => '500.00', 'iznos_uplate' => '0.00'],
        ],
    ]);
    $client = Client::create(['ime' => 'Amar', 'prezime' => 'Test', 'adresa' => 'Test address', 'broj_telefona' => '+38761000000', 'datum_rodjenja' => '1990-01-01', 'broj_dokumenta' => fake()->unique()->numerify('#########')]);
    ReservationClient::create(['rezervacija_id' => $reservation->id, 'klijent_id' => $client->id, 'paket_id' => $package->id]);

    return $reservation;
}

test('proformas become overdue only after their due date', function (): void {
    $reservation = paymentFollowUpReservation(['proforma_payment_days' => 7]);
    CarbonImmutable::setTestNow('2026-12-08 23:59:59 Europe/Sarajevo');
    expect($this->payments->forReservation($reservation)['tone'])->toBeNull();

    CarbonImmutable::setTestNow('2026-12-09 00:00:00 Europe/Sarajevo');
    expect($this->payments->forReservation($reservation))->toMatchArray([
        'tone' => 'amber',
        'proforma' => ['deadline' => '2026-12-08', 'outstanding_amount' => 300.0],
    ]);
});

test('full payment warning begins on the deadline in Sarajevo and takes priority', function (): void {
    $reservation = paymentFollowUpReservation(['proforma_payment_days' => 7, 'full_payment_days_before_departure' => 7]);
    CarbonImmutable::setTestNow('2026-12-22 22:59:59 UTC');
    expect($this->payments->forReservation($reservation)['tone'])->toBe('amber');

    CarbonImmutable::setTestNow('2026-12-22 23:00:00 UTC');
    expect($this->payments->forReservation($reservation))->toMatchArray([
        'tone' => 'red',
        'proforma' => ['deadline' => '2026-12-08', 'outstanding_amount' => 800.0],
        'full_payment' => ['deadline' => '2026-12-23', 'outstanding_amount' => 800.0],
    ]);
});

test('payment dates and legacy rows cannot settle a reservation', function (): void {
    $reservation = paymentFollowUpReservation(['proforma_payment_days' => 7, 'full_payment_days_before_departure' => 7], [
        ['datum_predracuna' => '2026-12-01', 'iznos_predracuna' => '500', 'datum_uplate' => '2026-12-05'],
        '2026-12-10',
    ]);
    expect($this->payments->isFullyPaid($reservation))->toBeFalse()
        ->and($this->payments->paidInstallmentCount($reservation))->toBe(0)
        ->and($this->payments->forReservation($reservation)['full_payment']['outstanding_amount'])->toBe(1000.0);
});

test('missing proforma amounts remain overdue and are reported as unknown', function (): void {
    $reservation = paymentFollowUpReservation(['proforma_payment_days' => 7], [
        ['datum_predracuna' => '2026-12-01', 'datum_uplate' => '2026-12-02', 'iznos_uplate' => '200'],
    ]);
    expect($this->payments->forReservation($reservation))->toMatchArray([
        'tone' => 'amber', 'proforma' => ['deadline' => '2026-12-08', 'outstanding_amount' => null],
    ]);
});

test('fully paid and cancelled reservations clear both warnings', function (string $settlement): void {
    $reservation = paymentFollowUpReservation(['proforma_payment_days' => 7, 'full_payment_days_before_departure' => 7]);
    if ($settlement === 'amount') {
        $reservation->rate = [['iznos_uplate' => '1000']];
    } elseif ($settlement === 'paid') {
        $reservation->placanje = 'placeno';
    } else {
        $reservation->status = 'otkazana';
    }
    expect($this->payments->forReservation($reservation))->toBe(['tone' => null, 'proforma' => null, 'full_payment' => null]);
})->with(['amount', 'paid', 'cancelled']);

test('clearing and changing arrangement terms immediately recalculates existing reservations', function (): void {
    $reservation = paymentFollowUpReservation(['proforma_payment_days' => 7, 'full_payment_days_before_departure' => 7]);
    $reservation->arrangement->update(['proforma_payment_days' => 30, 'full_payment_days_before_departure' => 1]);
    expect($this->payments->forReservation($reservation)['tone'])->toBeNull();

    $reservation->arrangement->update(['proforma_payment_days' => null, 'full_payment_days_before_departure' => null]);
    CarbonImmutable::setTestNow('2027-01-10');
    expect($this->payments->forReservation($reservation)['tone'])->toBeNull();
});

test('payment obligations remain after departure', function (): void {
    $reservation = paymentFollowUpReservation(['proforma_payment_days' => 7, 'full_payment_days_before_departure' => 7]);
    CarbonImmutable::setTestNow('2027-01-10');
    expect($this->payments->forReservation($reservation)['tone'])->toBe('red');
});

test('full payment includes all additional charges and discounts with cent precision', function (): void {
    $reservation = paymentFollowUpReservation(['full_payment_days_before_departure' => 7]);
    $reservation->reservationClients()->first()->update([
        'dodatno_na_cijenu' => 10.10, 'boravisna_taksa' => 20.20, 'osiguranje' => 30.30,
        'doplata_jednokrevetna_soba' => 40.40, 'doplata_dodatno_sjediste' => 50.50,
        'doplata_sjediste_po_zelji' => 60.60, 'popust' => 12.12,
    ]);
    $reservation->rate = [['iznos_uplate' => '1199.97']];
    expect($this->payments->forReservation($reservation)['full_payment']['outstanding_amount'])->toBe(0.01);
    $reservation->rate = [['iznos_uplate' => '1199.98']];
    expect($this->payments->forReservation($reservation)['tone'])->toBeNull();
});

test('dashboard groups overdue proformas and includes the same reservation in both lists', function (): void {
    $reservation = paymentFollowUpReservation(['proforma_payment_days' => 7, 'full_payment_days_before_departure' => 7]);
    $cancelled = paymentFollowUpReservation(['proforma_payment_days' => 7, 'full_payment_days_before_departure' => 7]);
    $cancelled->update(['status' => 'otkazana']);
    paymentFollowUpReservation();

    $this->get('/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('overdue_proformas', 1)
        ->where('overdue_proformas.0.id', $reservation->id)
        ->where('overdue_proformas.0.passengers', 'Amar Test')
        ->where('overdue_proformas.0.outstanding_amount', 800)
        ->where('overdue_proformas.0.deadline', '2026-12-08')
        ->has('full_payment_due', 1)
        ->where('full_payment_due.0.id', $reservation->id)
        ->where('full_payment_due.0.deadline', '2026-12-23')
    );
    $this->get('/rezervacije?aranzman_id='.$reservation->aranzman_id)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('rezervacije.data.0.payment_follow_up.tone', 'red')
        ->where('rezervacije.data.0.payment_status.tone', 'warning')
    );
});

test('arrangement terms accept only supported days and can be cleared', function (): void {
    $reservation = paymentFollowUpReservation();
    $arrangement = $reservation->arrangement;
    $payload = [
        'sifra' => $arrangement->sifra, 'destinacija' => 'Sarajevo', 'naziv_putovanja' => 'Winter trip',
        'datum_polaska' => '2026-12-30', 'datum_povratka' => '2027-01-02',
        'paketi' => [['id' => $reservation->reservationClients->first()->paket_id, 'naziv' => 'Standard', 'cijena' => 1000, 'is_active' => true]],
        'proforma_payment_days' => 7, 'full_payment_days_before_departure' => 14,
    ];
    $url = '/aranzmani/'.$arrangement->id;
    $this->patch($url, $payload)->assertSessionHasNoErrors()->assertRedirect();
    expect($arrangement->fresh()->proforma_payment_days)->toBe(7)
        ->and($arrangement->fresh()->full_payment_days_before_departure)->toBe(14);

    $this->patch($url, [...$payload, 'proforma_payment_days' => 8, 'full_payment_days_before_departure' => 0])
        ->assertSessionHasErrors(['proforma_payment_days', 'full_payment_days_before_departure']);
    $this->patch($url, [...$payload, 'proforma_payment_days' => '', 'full_payment_days_before_departure' => ''])
        ->assertSessionHasNoErrors()->assertRedirect();
    expect($arrangement->fresh()->proforma_payment_days)->toBeNull()
        ->and($arrangement->fresh()->full_payment_days_before_departure)->toBeNull();
});
