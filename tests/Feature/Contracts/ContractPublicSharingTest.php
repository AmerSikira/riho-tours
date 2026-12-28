<?php

use App\Models\Arrangement;
use App\Models\ArrangementPackage;
use App\Models\Client;
use App\Models\ContractTemplate;
use App\Models\Reservation;
use App\Models\ReservationClient;
use App\Models\User;
use App\Services\Contracts\ContractCopyService;
use App\Services\Contracts\ContractDocument;
use App\Services\Contracts\ContractGenerationService;
use Database\Seeders\RolesSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Spatie\LaravelPdf\Facades\Pdf;

afterEach(function (): void {
    Carbon::setTestNow();
});

function contractSharingUser(): User
{
    test()->seed(RolesSeeder::class);

    $user = User::factory()->create();
    $user->assignRole('agent');

    return $user;
}

function contractSharingArrangement(User $user): Arrangement
{
    return Arrangement::query()->create([
        'sifra' => 'ARR-'.Str::uuid(),
        'destinacija' => 'Sarajevo',
        'naziv_putovanja' => 'Shared Contract Trip',
        'opis_putovanja' => 'Travel arrangement used for public contract sharing tests.',
        'datum_polaska' => '2026-06-01',
        'datum_povratka' => '2026-06-07',
        'trajanje_dana' => 7,
        'tip_prevoza' => 'bus',
        'tip_smjestaja' => 'hotel',
        'is_active' => true,
        'subagentski_aranzman' => false,
        'created_by' => $user->id,
        'updated_by' => $user->id,
    ]);
}

function contractSharingTemplate(User $user, bool $subagent = false): ContractTemplate
{
    return ContractTemplate::query()->create([
        'template_key' => $subagent ? 'subagent-share-test' : 'standard-share-test',
        'version' => 1,
        'name' => $subagent ? 'Subagent Share Contract' : 'Standard Share Contract',
        'html_template' => '<p>{{ contract.number }}</p>',
        'is_active' => true,
        'subagentski_ugovor' => $subagent,
        'created_by' => $user->id,
        'updated_by' => $user->id,
    ]);
}

function contractSharingReservation(Arrangement $arrangement, User $user, ?ContractTemplate $template = null): Reservation
{
    return Reservation::query()->create([
        'aranzman_id' => $arrangement->id,
        'contract_template_id' => $template?->id,
        'ime_prezime' => 'Test Traveler',
        'email' => 'traveler@example.com',
        'telefon' => '+38761111222',
        'broj_putnika' => 1,
        'status' => 'potvrdjena',
        'placanje' => 'placeno',
        'created_by' => $user->id,
        'updated_by' => $user->id,
    ]);
}

function contractSharingPackage(Arrangement $arrangement, User $user): ArrangementPackage
{
    return ArrangementPackage::query()->create([
        'aranzman_id' => $arrangement->id,
        'naziv' => 'Standard',
        'opis' => null,
        'cijena' => 1200,
        'smjestaj_trosak' => 400,
        'transport_trosak' => 150,
        'fakultativne_stvari_trosak' => 50,
        'ostalo_trosak' => 25,
        'is_active' => true,
        'created_by' => $user->id,
        'updated_by' => $user->id,
    ]);
}

function contractSharingClient(User $user): Client
{
    return Client::query()->create([
        'ime' => 'Amina',
        'prezime' => 'Test',
        'broj_dokumenta' => '123456789',
        'datum_rodjenja' => '1995-05-05',
        'adresa' => 'Test address',
        'city' => 'Sarajevo',
        'broj_telefona' => '+38761111222',
        'email' => 'amina@example.com',
        'created_by' => $user->id,
        'updated_by' => $user->id,
    ]);
}

function fakeContractPdfGeneration(int $times = 1, string $pdfContent = '%PDF-1.4 test contract'): void
{
    $mock = Mockery::mock(ContractGenerationService::class);
    $mock->shouldReceive('generate')
        ->times($times)
        ->andReturnUsing(fn (Reservation $reservation): ContractDocument => new ContractDocument(
            contractNumber: $reservation->documentNumber(),
            renderedHtml: '<p>contract</p>',
            pdfContent: $pdfContent,
            data: ['contract' => ['number' => $reservation->documentNumber()]],
            computedPlaceholders: [],
            generatedAt: Carbon::now(),
        ));

    app()->instance(ContractGenerationService::class, $mock);
}

test('contract share prepares one private pdf and public signature link', function (): void {
    Carbon::setTestNow('2026-05-20 10:00:00');
    Storage::fake('local');
    config(['contracts.public_access_days' => 30]);

    $user = contractSharingUser();
    $arrangement = contractSharingArrangement($user);
    $template = contractSharingTemplate($user);
    $reservation = contractSharingReservation($arrangement, $user, $template);
    fakeContractPdfGeneration();

    $response = $this
        ->actingAs($user)
        ->postJson(route('rezervacije.ugovor.podijeli', $reservation));

    $response
        ->assertOk()
        ->assertJsonPath('expires_at', '2026-06-19T10:00:00+00:00');

    $shareUrl = (string) $response->json('url');
    $shareSignature = (string) $response->json('signature');
    expect($shareUrl)->toContain('/javni/ugovor/'.$reservation->id.'/pdf?signature=');
    expect(parse_url($shareUrl, PHP_URL_QUERY))->toContain('signature='.$shareSignature);

    $reservation->refresh();
    expect($reservation->contract_pdf_path)->toBe("contracts/reservations/{$reservation->id}/contract.pdf")
        ->and($reservation->contract_expires_at?->toDateTimeString())->toBe('2026-06-19 10:00:00')
        ->and($shareSignature)->toBe($reservation->contractAccessSignature())
        ->and($reservation->contract_access_signature_hash)->toHaveLength(64)
        ->and(Reservation::hashContractAccessSignature($reservation->contractAccessSignature()))
        ->toBe($reservation->contract_access_signature_hash);

    Storage::disk('local')->assertExists($reservation->contract_pdf_path);
    Storage::disk('local')->assertExists($reservation->contract_pdf_path.'.meta.json');

    $publicPath = parse_url($shareUrl, PHP_URL_PATH).'?'.parse_url($shareUrl, PHP_URL_QUERY);

    $publicResponse = $this->get($publicPath);
    $publicResponse
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertSee('%PDF-1.4 test contract', false);
    expect((string) $publicResponse->headers->get('Cache-Control'))
        ->toContain('no-store')
        ->toContain('no-cache');

    $this->get(route('javni.ugovor.pdf', [
        'rezervacija' => $reservation->id,
        'signature' => 'bad-signature',
    ], false))->assertNotFound();
});

test('public contract link refreshes stale stored copy before streaming', function (): void {
    Carbon::setTestNow('2026-05-20 10:00:00');
    Storage::fake('local');

    $user = contractSharingUser();
    $arrangement = contractSharingArrangement($user);
    $template = contractSharingTemplate($user);
    $reservation = contractSharingReservation($arrangement, $user, $template);
    $signature = $reservation->contractAccessSignature();
    $path = "contracts/reservations/{$reservation->id}/contract.pdf";

    Storage::disk('local')->put($path, '%PDF-1.4 stale TRN contract');
    $reservation->forceFill([
        'contract_pdf_path' => $path,
        'contract_expires_at' => Carbon::now()->addDay(),
        'contract_access_signature_hash' => Reservation::hashContractAccessSignature($signature),
    ])->saveQuietly();

    fakeContractPdfGeneration(pdfContent: '%PDF-1.4 refreshed Broj računa contract');

    $publicResponse = $this->get(route('javni.ugovor.pdf', [
        'rezervacija' => $reservation->id,
        'signature' => $signature,
    ], false));
    $publicResponse
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertSee('%PDF-1.4 refreshed Broj računa contract', false);
    expect((string) $publicResponse->headers->get('Cache-Control'))
        ->toContain('no-store')
        ->toContain('no-cache');

    expect(Storage::disk('local')->get($path))->toBe('%PDF-1.4 refreshed Broj računa contract');
    Storage::disk('local')->assertExists($path.'.meta.json');
});

test('contract share reuses unexpired stored copy and extends expiration', function (): void {
    Carbon::setTestNow('2026-05-20 10:00:00');
    Storage::fake('local');
    config(['contracts.public_access_days' => 30]);

    $user = contractSharingUser();
    $arrangement = contractSharingArrangement($user);
    $template = contractSharingTemplate($user);
    $reservation = contractSharingReservation($arrangement, $user, $template);
    fakeContractPdfGeneration();

    $firstResponse = $this
        ->actingAs($user)
        ->postJson(route('rezervacije.ugovor.podijeli', $reservation))
        ->assertOk();

    Carbon::setTestNow('2026-05-21 10:00:00');

    $secondResponse = $this
        ->actingAs($user)
        ->postJson(route('rezervacije.ugovor.podijeli', $reservation))
        ->assertOk();

    $reservation->refresh();
    expect($secondResponse->json('url'))->toBe($firstResponse->json('url'))
        ->and($reservation->contract_pdf_path)->toBe("contracts/reservations/{$reservation->id}/contract.pdf")
        ->and($reservation->contract_expires_at?->toDateTimeString())->toBe('2026-06-20 10:00:00');
});

test('public contract remains available when refreshing its render revision fails', function (): void {
    Carbon::setTestNow('2026-05-20 10:00:00');
    Storage::fake('local');

    $user = contractSharingUser();
    $arrangement = contractSharingArrangement($user);
    $template = contractSharingTemplate($user);
    $reservation = contractSharingReservation($arrangement, $user, $template);
    $path = "contracts/reservations/{$reservation->id}/contract.pdf";
    Storage::disk('local')->put($path, '%PDF-1.4 existing valid contract');
    $reservation->forceFill([
        'contract_pdf_path' => $path,
        'contract_expires_at' => Carbon::now()->addDay(),
    ])->saveQuietly();

    $mock = Mockery::mock(ContractGenerationService::class);
    $mock->shouldReceive('generate')->once()->andThrow(new RuntimeException('PDF renderer unavailable.'));
    app()->instance(ContractGenerationService::class, $mock);

    $this->get(route('javni.ugovor.pdf', [
        'rezervacija' => $reservation->id,
        'signature' => $reservation->contractAccessSignature(),
    ], false))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertSee('%PDF-1.4 existing valid contract', false);

    expect($reservation->fresh()->contract_expires_at->toDateTimeString())->toBe('2026-05-21 10:00:00');
});

test('public contract rejects unavailable copies and invalid access without rendering', function (string $failure): void {
    Carbon::setTestNow('2026-05-20 10:00:00');
    Storage::fake('local');

    $user = contractSharingUser();
    $arrangement = contractSharingArrangement($user);
    $template = contractSharingTemplate($user);
    $reservation = contractSharingReservation($arrangement, $user, $template);
    $path = "contracts/reservations/{$reservation->id}/contract.pdf";
    Storage::disk('local')->put($path, '%PDF-1.4 private contract');
    $reservation->forceFill([
        'contract_pdf_path' => $failure === 'invalidated' ? null : $path,
        'contract_expires_at' => $failure === 'expired' ? Carbon::now()->subSecond() : Carbon::now()->addDay(),
    ])->saveQuietly();

    if ($failure === 'missing') {
        Storage::disk('local')->delete($path);
    }

    $mock = Mockery::mock(ContractGenerationService::class);
    $mock->shouldNotReceive('generate');
    app()->instance(ContractGenerationService::class, $mock);

    $this->get(route('javni.ugovor.pdf', [
        'rezervacija' => $reservation->id,
        'signature' => $failure === 'invalid signature' ? 'invalid' : $reservation->contractAccessSignature(),
    ], false))->assertNotFound();
})->with(['expired', 'missing', 'invalidated', 'invalid signature']);

test('contract share opportunistically clears expired copies without deleting reservations', function (): void {
    Carbon::setTestNow('2026-05-20 10:00:00');
    Storage::fake('local');
    config(['contracts.public_access_days' => 30]);

    $user = contractSharingUser();
    $arrangement = contractSharingArrangement($user);
    $template = contractSharingTemplate($user);
    $expiredReservation = contractSharingReservation($arrangement, $user, $template);
    $targetReservation = contractSharingReservation($arrangement, $user, $template);
    $expiredPath = "contracts/reservations/{$expiredReservation->id}/contract.pdf";

    Storage::disk('local')->put($expiredPath, '%PDF expired');
    $expiredReservation->forceFill([
        'contract_pdf_path' => $expiredPath,
        'contract_expires_at' => Carbon::now()->subMinute(),
    ])->saveQuietly();

    fakeContractPdfGeneration();

    $this
        ->actingAs($user)
        ->postJson(route('rezervacije.ugovor.podijeli', $targetReservation))
        ->assertOk();

    $expiredReservation->refresh();
    expect($expiredReservation->deleted_at)->toBeNull()
        ->and($expiredReservation->contract_pdf_path)->toBeNull()
        ->and($expiredReservation->contract_expires_at)->toBeNull();

    Storage::disk('local')->assertMissing($expiredPath);
});

test('public financial document preview computes package cost from cost component fields', function (): void {
    Carbon::setTestNow('2026-06-02 10:00:00');

    $user = contractSharingUser();
    $arrangement = contractSharingArrangement($user);
    $reservation = contractSharingReservation($arrangement, $user);
    $package = contractSharingPackage($arrangement, $user);
    $client = contractSharingClient($user);

    ReservationClient::query()->create([
        'rezervacija_id' => $reservation->id,
        'klijent_id' => $client->id,
        'paket_id' => $package->id,
        'dodatno_na_cijenu' => 10,
        'popust' => 5,
        'boravisna_taksa' => 3,
        'osiguranje' => 2,
        'doplata_jednokrevetna_soba' => 0,
        'doplata_dodatno_sjediste' => 0,
        'doplata_sjediste_po_zelji' => 0,
    ]);

    $url = URL::temporarySignedRoute(
        'javni.finansijski-dokumenti.pregled',
        now()->addDay(),
        [
            'rezervacija' => $reservation->id,
            'tip' => 'predracun',
        ],
        absolute: false
    );

    $this->get($url)
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
});

test('repeated shares and guest downloads keep the same usable link', function (): void {
    Carbon::setTestNow('2026-05-20 10:00:00');
    Storage::fake('local');
    $user = contractSharingUser();
    $arrangement = contractSharingArrangement($user);
    $template = contractSharingTemplate($user);
    $reservations = collect(range(1, 10))->map(fn () => contractSharingReservation($arrangement, $user, $template));
    fakeContractPdfGeneration(10);
    $links = [];

    // Exercise 1,000 sends and 2,000 unauthenticated opens, including download responses.
    foreach (range(1, 100) as $round) {
        foreach ($reservations as $reservation) {
            $response = $this->actingAs($user)->postJson(route('rezervacije.ugovor.podijeli', $reservation))->assertOk();
            $url = $response->json('url');
            $links[$reservation->id] ??= $url;
            expect($url)->toBe($links[$reservation->id]);
            $path = parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY);
            $this->app['auth']->forgetGuards();
            $this->assertGuest();
            $this->get($path)->assertOk()->assertContent('%PDF-1.4 test contract');
            $this->get($path.'&download=1')->assertOk()->assertContent('%PDF-1.4 test contract');
        }
    }
});

test('contract access ends at the exact expiration instant', function (): void {
    Carbon::setTestNow('2026-05-20 10:00:00');
    Storage::fake('local');
    $user = contractSharingUser();
    $arrangement = contractSharingArrangement($user);
    $template = contractSharingTemplate($user);
    $reservation = contractSharingReservation($arrangement, $user, $template);
    fakeContractPdfGeneration();
    $share = app(ContractCopyService::class)->prepareShare($reservation, $template);

    Carbon::setTestNow($share->expiresAt);
    expect(app(ContractCopyService::class)->canOpen($reservation->fresh(), $share->signature))->toBeFalse();
});

test('cleanup rechecks reservations renewed after its initial expired scan', function (): void {
    Carbon::setTestNow('2026-05-20 10:00:00');
    Storage::fake('local');
    $user = contractSharingUser();
    $arrangement = contractSharingArrangement($user);
    $template = contractSharingTemplate($user);
    $reservation = contractSharingReservation($arrangement, $user, $template);
    $path = "contracts/reservations/{$reservation->id}/contract.pdf";
    Storage::disk('local')->put($path, '%PDF-1.4 renewed copy');
    $reservation->forceFill(['contract_pdf_path' => $path, 'contract_expires_at' => now()->subSecond()])->saveQuietly();

    // Inject a renewal after SQL fetched its old rows, before cleanup acts on that snapshot.
    $renewed = false;
    DB::listen(function ($query) use ($reservation, &$renewed): void {
        if (! $renewed && str_starts_with($query->sql, 'select') && str_contains($query->sql, '"contract_expires_at" <=')) {
            $renewed = true;
            DB::table('reservations')->where('id', $reservation->id)->update(['contract_expires_at' => now()->addDay()]);
        }
    });

    expect(app(ContractCopyService::class)->cleanupExpired())->toBe(0)
        ->and($renewed)->toBeTrue()
        ->and($reservation->fresh()->contract_pdf_path)->toBe($path);
    Storage::disk('local')->assertExists($path);
});

test('a failed pdf write does not corrupt an existing shared copy', function (): void {
    Carbon::setTestNow('2026-05-20 10:00:00');
    $disk = Storage::fake('local');
    $user = contractSharingUser();
    $arrangement = contractSharingArrangement($user);
    $template = contractSharingTemplate($user);
    $reservation = contractSharingReservation($arrangement, $user, $template);
    $path = "contracts/reservations/{$reservation->id}/contract.pdf";
    $disk->put($path, '%PDF-1.4 existing complete copy');
    $reservation->forceFill(['contract_pdf_path' => $path, 'contract_expires_at' => now()->addDay()])->saveQuietly();
    fakeContractPdfGeneration();

    $failingDisk = Mockery::mock($disk);
    $failingDisk->shouldReceive('put')->andReturnUsing(function ($target) use ($disk): bool {
        $disk->put($target, '%PDF-1.4 partial');

        return false;
    });
    Storage::shouldReceive('disk')->with('local')->andReturn($failingDisk);

    expect(fn () => app(ContractCopyService::class)->refreshStaleCopy($reservation, $template))->toThrow(RuntimeException::class);
    expect($disk->get($path))->toBe('%PDF-1.4 existing complete copy');
});

test('a database failure while renewing a stale copy leaves the existing link usable', function (): void {
    Carbon::setTestNow('2026-05-20 10:00:00');
    $disk = Storage::fake('local');
    $user = contractSharingUser();
    $arrangement = contractSharingArrangement($user);
    $template = contractSharingTemplate($user);
    $reservation = contractSharingReservation($arrangement, $user, $template);
    $path = "contracts/reservations/{$reservation->id}/contract.pdf";
    $disk->put($path, '%PDF-1.4 existing complete copy');
    $reservation->forceFill(['contract_pdf_path' => $path, 'contract_expires_at' => now()->addDay()])->saveQuietly();
    fakeContractPdfGeneration();
    Reservation::saving(function (Reservation $saving) use ($reservation): void {
        if ($saving->id === $reservation->id) {
            throw new RuntimeException('Database unavailable.');
        }
    });

    expect(fn () => app(ContractCopyService::class)->prepareShare($reservation, $template))->toThrow(RuntimeException::class);
    expect($disk->get($path))->toBe('%PDF-1.4 existing complete copy');
    expect(app(ContractCopyService::class)->canOpen($reservation->fresh(), $reservation->contractAccessSignature()))->toBeTrue();
});

test('storage faults never publish partial pdf bytes or extend failed shares', function (string $fault): void {
    Carbon::setTestNow('2026-05-20 10:00:00');
    $disk = Storage::fake('local');
    $user = contractSharingUser();
    $arrangement = contractSharingArrangement($user);
    $template = contractSharingTemplate($user);
    $reservation = contractSharingReservation($arrangement, $user, $template);
    $path = "contracts/reservations/{$reservation->id}/contract.pdf";
    $original = '%PDF-1.4 original complete copy';
    $replacement = '%PDF-1.4 replacement complete copy';
    $disk->put($path, $original);
    $expiresAt = now()->addDay();
    $reservation->forceFill(['contract_pdf_path' => $path, 'contract_expires_at' => $expiresAt])->saveQuietly();
    fakeContractPdfGeneration(pdfContent: $replacement);

    $failingDisk = Mockery::mock($disk);
    if (in_array($fault, ['partial write', 'metadata write', 'partial metadata write'], true)) {
        $failingDisk->shouldReceive('put')->andReturnUsing(function ($target, $content) use ($disk, $fault): bool {
            if ($fault === 'partial write' || str_ends_with($target, '.meta.json')) {
                $disk->put($target, 'partial bytes');

                // Also catch short writes incorrectly reported as successful by the adapter.
                return in_array($fault, ['partial write', 'partial metadata write'], true);
            }

            return $disk->put($target, $content);
        });
    } else {
        $failingDisk->shouldReceive('move')->andReturnUsing(function ($from, $to) use ($disk, $fault): bool {
            if (($fault === 'pdf rename' && str_ends_with($to, '.pdf'))
                || ($fault === 'metadata rename' && str_ends_with($to, '.meta.json'))) {
                return false;
            }

            return $disk->move($from, $to);
        });
    }
    Storage::shouldReceive('disk')->with('local')->andReturn($failingDisk);

    expect(fn () => app(ContractCopyService::class)->prepareShare($reservation, $template))->toThrow(RuntimeException::class);
    expect($disk->get($path))->toBeIn([$original, $replacement])
        ->and($reservation->fresh()->contract_expires_at->toDateTimeString())->toBe($expiresAt->toDateTimeString())
        ->and(collect($disk->allFiles('contracts'))->filter(fn ($file) => str_contains($file, '.tmp')))->toHaveCount(0);
})->with(['partial write', 'metadata write', 'partial metadata write', 'pdf rename', 'metadata rename']);

test('mixed reservation lifecycles preserve stable signatures and correct availability', function (): void {
    Carbon::setTestNow('2026-05-20 10:00:00');
    Storage::fake('local');
    $user = contractSharingUser();
    $arrangement = contractSharingArrangement($user);
    $template = contractSharingTemplate($user);
    $reservations = collect(range(1, 5))->map(fn () => contractSharingReservation($arrangement, $user, $template));
    $signatures = $reservations->mapWithKeys(fn ($reservation) => [$reservation->id => $reservation->contractAccessSignature()]);
    $mock = Mockery::mock(ContractGenerationService::class);
    $mock->shouldReceive('generate')->andReturnUsing(fn (Reservation $reservation) => new ContractDocument(
        $reservation->documentNumber(), '<p>Lifecycle contract</p>', '%PDF-1.4 lifecycle copy', [], [], now(),
    ));
    app()->instance(ContractGenerationService::class, $mock);
    $service = app(ContractCopyService::class);
    $random = new Randomizer(new Mt19937(7142026));
    $expires = array_fill_keys($reservations->pluck('id')->all(), null);

    foreach (range(1, 1000) as $step) {
        $reservation = $reservations[$random->getInt(0, 4)];
        switch ($random->getInt(0, 4)) {
            case 0:
                $share = $service->prepareShare($reservation, $template);
                $expires[$reservation->id] = $share->expiresAt->copy();
                expect($share->signature)->toBe($signatures[$reservation->id]);
                break;
            case 1:
                $service->invalidate($reservation);
                $expires[$reservation->id] = null;
                break;
            case 2:
                Carbon::setTestNow(now()->addDays($random->getInt(1, 35)));
                break;
            case 3:
                $service->cleanupExpired();
                break;
        }

        foreach ($reservations as $current) {
            $current->refresh();
            $expected = $expires[$current->id] !== null && now()->lessThan($expires[$current->id]);
            expect($service->canOpen($current, $signatures[$current->id]))->toBe($expected);
            expect($current->contractAccessSignature())->toBe($signatures[$current->id]);
        }
    }
});

test('real pdf generation produces shareable complete documents on the first attempt', function (bool $forceFallback): void {
    Storage::fake('local');
    if ($forceFallback) {
        Pdf::shouldReceive('view')->times(3)->andThrow(new RuntimeException('Primary renderer unavailable.'));
    }
    $user = contractSharingUser();
    $arrangement = contractSharingArrangement($user);
    $template = contractSharingTemplate($user);
    $template->update(['html_template' => '<h1>Ugovor {{ contract.number }}</h1><p>Čćžšđ</p>']);

    foreach (range(1, 3) as $attempt) {
        $reservation = contractSharingReservation($arrangement, $user, $template);
        $share = app(ContractCopyService::class)->prepareShare($reservation, $template);
        $this->app['auth']->forgetGuards();
        $response = $this->get(route('javni.ugovor.pdf', ['rezervacija' => $reservation->id, 'signature' => $share->signature], false))->assertOk();
        $pdf = $response->getContent();
        expect($pdf)->toStartWith('%PDF-')->toContain('%%EOF');
        $response->assertHeader('Content-Length', (string) strlen($pdf));
    }
})->with(['normal rendering' => false, 'forced DOMPDF fallback' => true]);

test('a failed refresh read keeps the complete pdf already loaded for the recipient', function (): void {
    Carbon::setTestNow('2026-05-20 10:00:00');
    $disk = Storage::fake('local');
    $user = contractSharingUser();
    $arrangement = contractSharingArrangement($user);
    $template = contractSharingTemplate($user);
    $reservation = contractSharingReservation($arrangement, $user, $template);
    fakeContractPdfGeneration();
    $share = app(ContractCopyService::class)->prepareShare($reservation, $template);
    $failingDisk = Mockery::mock($disk);
    $failingDisk->shouldReceive('get')->withAnyArgs()->andReturnUsing(fn ($path) => $disk->get($path))->byDefault();
    $failingDisk->shouldReceive('get')->with($share->path)->twice()->andReturn('%PDF-1.4 test contract', null);
    Storage::shouldReceive('disk')->with('local')->andReturn($failingDisk);

    $this->get(route('javni.ugovor.pdf', ['rezervacija' => $reservation->id, 'signature' => $share->signature], false))
        ->assertOk()->assertContent('%PDF-1.4 test contract');
});

test('malformed or foreign signatures cannot open a contract', function (): void {
    Storage::fake('local');
    $user = contractSharingUser();
    $arrangement = contractSharingArrangement($user);
    $template = contractSharingTemplate($user);
    $reservation = contractSharingReservation($arrangement, $user, $template);
    $other = contractSharingReservation($arrangement, $user, $template);
    fakeContractPdfGeneration();
    $share = app(ContractCopyService::class)->prepareShare($reservation, $template);

    foreach (['', '0', strtoupper($share->signature), str_repeat('a', 10000), ['nested'], $other->contractAccessSignature()] as $signature) {
        $this->get(route('javni.ugovor.pdf', ['rezervacija' => $reservation->id, 'signature' => $signature], false))->assertNotFound();
    }
});

test('failed rendering never returns a successful share url and the next attempt recovers', function (?string $pdf): void {
    Storage::fake('local');
    $user = contractSharingUser();
    $arrangement = contractSharingArrangement($user);
    $template = contractSharingTemplate($user);
    $reservation = contractSharingReservation($arrangement, $user, $template);
    $mock = Mockery::mock(ContractGenerationService::class);
    $mock->shouldReceive('generate')->once()->andReturn(new ContractDocument('', '', $pdf, [], [], now()));
    app()->instance(ContractGenerationService::class, $mock);
    $this->actingAs($user)->postJson(route('rezervacije.ugovor.podijeli', $reservation))
        ->assertStatus(500)->assertJsonMissingPath('url');
    expect($reservation->fresh()->contract_pdf_path)->toBeNull()
        ->and($reservation->fresh()->contract_expires_at)->toBeNull();

    fakeContractPdfGeneration();
    $response = $this->actingAs($user)->postJson(route('rezervacije.ugovor.podijeli', $reservation))->assertOk();
    $this->app['auth']->forgetGuards();
    $this->get($response->json('url'))->assertOk()->assertContent('%PDF-1.4 test contract');
})->with(['no pdf' => [null], 'empty pdf' => ['']]);

// Sharing must follow the active request even when APP_URL points to another environment.
test('document share links use the current request origin', function (string $origin, string $configuredUrl): void {
    config(['app.url' => $configuredUrl]);
    Storage::fake('local');
    $user = contractSharingUser();
    $arrangement = contractSharingArrangement($user);
    $template = contractSharingTemplate($user);
    $reservation = contractSharingReservation($arrangement, $user, $template);
    $reservation->update([
        'placanje' => 'na_rate',
        'broj_rata' => 1,
        'rate' => [[
            'datum_predracuna' => '2026-12-28',
            'iznos_predracuna' => '100',
            'datum_avansne_fakture' => '2026-12-28',
            'iznos_avansne_fakture' => '100',
        ]],
    ]);

    $this->actingAs($user)->get($origin.'/rezervacije/'.$reservation->id.'/uredi')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('rezervacija.financial_document_links', 4)
            ->where('rezervacija.financial_document_links', function ($documents) use ($origin): bool {
                foreach ($documents as $document) {
                    expect($document['share_url'])->toStartWith($origin.'/javni/finansijski-dokumenti/');
                    expect(parse_url($document['share_url'], PHP_URL_QUERY))->toContain('signature=');
                }

                return true;
            }));

    fakeContractPdfGeneration();
    $response = $this->postJson($origin.'/rezervacije/'.$reservation->id.'/ugovor/podijeli')->assertOk();
    expect($response->json('url'))->toStartWith($origin.'/javni/ugovor/'.$reservation->id.'/pdf?signature=');
    $this->get($response->json('url'))->assertOk()->assertContent('%PDF-1.4 test contract');
})->with([
    'production domain with localhost configuration' => ['https://app.rihotours.ba', 'http://localhost:8000'],
    'another domain' => ['https://preview.rihotours.ba', 'https://app.rihotours.ba'],
    'localhost with a custom port' => ['http://localhost:8123', 'https://app.rihotours.ba'],
]);
