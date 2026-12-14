<?php

namespace App\Http\Controllers;

use App\Models\Arrangement;
use App\Models\ArrangementPackage;
use App\Models\Client;
use App\Models\Reservation;
use App\Models\ReservationClient;
use App\Services\Payments\PaymentFollowUpService;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Display dashboard statistics and latest records.
     */
    public function __invoke(PaymentFollowUpService $payments): Response
    {
        $latestRezervacije = Reservation::query()
            ->with([
                'arrangement:id,naziv_putovanja,sifra,datum_polaska,datum_povratka,proforma_payment_days,full_payment_days_before_departure',
                'reservationClients.package:id,cijena',
                'reservationClients.client:id,ime,prezime',
            ])
            ->latest('id')
            ->limit(8)
            ->get()
            ->map(function (Reservation $rezervacija) use ($payments): array {
                $klijenti = $rezervacija->reservationClients
                    ->map(fn (ReservationClient $stavka) => trim("{$stavka->client?->ime} {$stavka->client?->prezime}"))
                    ->filter()
                    ->values();

                return [
                    'id' => $rezervacija->id,
                    'putnici' => $klijenti->isNotEmpty()
                        ? $klijenti->implode(', ')
                        : $rezervacija->ime_prezime,
                    'broj_putnika' => $rezervacija->broj_putnika,
                    'status' => $rezervacija->status,
                    'payment_follow_up' => $payments->forReservation($rezervacija),
                    'aranzman' => [
                        'id' => $rezervacija->arrangement?->id,
                        'sifra' => $rezervacija->arrangement?->sifra,
                        'naziv_putovanja' => $rezervacija->arrangement?->naziv_putovanja,
                    ],
                    'created_at' => $rezervacija->created_at?->toDateString(),
                ];
            });

        $latestAranzmani = Arrangement::query()
            ->whereDate('datum_polaska', '>=', now()->toDateString())
            ->orderBy('datum_polaska')
            ->limit(8)
            ->get(['id', 'sifra', 'naziv_putovanja', 'destinacija', 'datum_polaska', 'datum_povratka'])
            ->map(fn (Arrangement $aranzman) => [
                'id' => $aranzman->id,
                'sifra' => $aranzman->sifra,
                'naziv_putovanja' => $aranzman->naziv_putovanja,
                'destinacija' => $aranzman->destinacija,
                'datum_polaska' => $aranzman->datum_polaska?->toDateString(),
                'datum_povratka' => $aranzman->datum_povratka?->toDateString(),
            ]);

        $followUps = Reservation::query()
            ->where('status', '!=', 'otkazana')
            ->where('placanje', '!=', 'placeno')
            ->whereHas('arrangement', fn ($query) => $query
                ->whereNotNull('proforma_payment_days')
                ->orWhereNotNull('full_payment_days_before_departure'))
            ->with(['arrangement', 'reservationClients.client', 'reservationClients.package', 'client'])
            ->get()
            ->map(function (Reservation $reservation) use ($payments): array {
                $passengers = $reservation->reservationClients
                    ->map(fn (ReservationClient $passenger) => trim("{$passenger->client?->ime} {$passenger->client?->prezime}"))
                    ->filter()->implode(', ');

                return [
                    'id' => $reservation->id,
                    'order_num' => $reservation->order_num,
                    'passengers' => $passengers ?: ($reservation->client
                        ? trim("{$reservation->client->ime} {$reservation->client->prezime}")
                        : $reservation->ime_prezime),
                    'arrangement' => trim("{$reservation->arrangement?->sifra} - {$reservation->arrangement?->naziv_putovanja}"),
                    'payment_follow_up' => $payments->forReservation($reservation),
                ];
            });

        $paymentRows = fn (string $kind) => $followUps
            ->filter(fn (array $row) => $row['payment_follow_up'][$kind] !== null)
            ->map(fn (array $row) => [
                'id' => $row['id'],
                'order_num' => $row['order_num'],
                'passengers' => $row['passengers'],
                'arrangement' => $row['arrangement'],
                ...$row['payment_follow_up'][$kind],
            ])
            ->sortBy('deadline')->values();

        return Inertia::render('dashboard', [
            'overdue_proformas' => $paymentRows('proforma'),
            'full_payment_due' => $paymentRows('full_payment'),
            'stats' => [
                'broj_putnika' => Client::query()->count(),
                'broj_aranzmana' => Arrangement::query()->count(),
                'broj_programa' => ArrangementPackage::query()->count(),
                'broj_rezervacija' => Reservation::query()->count(),
            ],
            'latest_rezervacije' => $latestRezervacije,
            'latest_aranzmani' => $latestAranzmani,
        ]);
    }
}
