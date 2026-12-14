<?php

// Run independent PHP workers against a disposable SQLite database and private storage root.
// No production database, storage files, recipient accounts, or external URLs are used.
use App\Models\Arrangement;
use App\Models\ContractTemplate;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Contracts\ContractCopyService;
use App\Services\Contracts\ContractDocument;
use App\Services\Contracts\ContractGenerationService;
use Database\Seeders\RolesSeeder;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$completed = false;
register_shutdown_function(function () use (&$completed): void {
    if (! $completed) {
        exit(1);
    }
});

$worker = in_array($argv[1] ?? '', ['worker', 'crash'], true);
$root = $worker ? $argv[2] : sys_get_temp_dir().'/riho-contract-stress-'.bin2hex(random_bytes(8));
if (! $worker) {
    mkdir($root, 0700, true);
    touch($root.'/database.sqlite');
    mkdir($root.'/storage/framework/views', 0700, true);
}

foreach ([
    'APP_ENV' => 'testing',
    'APP_KEY' => 'base64:'.base64_encode(str_repeat('s', 32)),
    'APP_URL' => 'http://contract-stress.test',
    'DB_CONNECTION' => 'sqlite',
    'DB_DATABASE' => $root.'/database.sqlite',
    'DB_URL' => '',
    'CACHE_STORE' => 'array',
    'SESSION_DRIVER' => 'array',
    'LOG_CHANNEL' => 'single',
    'QUEUE_CONNECTION' => 'sync',
] as $key => $value) {
    putenv($key.'='.$value);
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->useStoragePath($root.'/storage');
$app->make(ConsoleKernel::class)->bootstrap();
config([
    'database.connections.sqlite.database' => $root.'/database.sqlite',
    'database.connections.sqlite.busy_timeout' => 10000,
    'filesystems.disks.local.root' => $root.'/storage/app/private',
    'view.compiled' => $root.'/storage/framework/views',
]);
if (! is_dir($root.'/storage/framework/views')) {
    mkdir($root.'/storage/framework/views', 0700, true);
}

// Refuse to migrate or exercise anything outside this run's disposable database.
if (config('database.default') !== 'sqlite'
    || config('database.connections.sqlite.database') !== $root.'/database.sqlite'
    || ! str_starts_with($root, sys_get_temp_dir().'/riho-contract-stress-')) {
    throw new RuntimeException('Stress-test isolation check failed.');
}

function stressPdf(): string
{
    return "%PDF-1.4\n".str_repeat('complete-contract-bytes-', 12000)."\n%%EOF";
}

$app->instance(ContractGenerationService::class, new class($root) extends ContractGenerationService
{
    public function __construct(private readonly string $root) {}

    public function generate(Reservation $reservation, ContractTemplate $template, bool $renderPdf = true): ContractDocument
    {
        if (($GLOBALS['argv'][1] ?? '') === 'crash') {
            file_put_contents($this->root.'/crash-locked', 'renderer entered while holding the lock');
            exit(23);
        }

        file_put_contents($this->root.'/renders.log', $reservation->id."\n", FILE_APPEND | LOCK_EX);
        usleep(75000);

        return new ContractDocument($reservation->documentNumber(), '<p>Stress contract</p>', stressPdf(), [], [], now());
    }
});

if ($worker) {
    $fixture = json_decode(file_get_contents($root.'/fixture.json'), true, flags: JSON_THROW_ON_ERROR);
    $service = app(ContractCopyService::class);
    $kernel = app(HttpKernel::class);
    $template = ContractTemplate::findOrFail($fixture['template']);
    $user = User::findOrFail($fixture['user']);
    $workerIndex = (int) $argv[3];
    $iterations = (int) $argv[4];
    for ($iteration = 0; $iteration < $iterations; $iteration++) {
        $id = $fixture['reservations'][($workerIndex + $iteration) % count($fixture['reservations'])];
        $reservation = Reservation::findOrFail($id);
        if (($argv[1] ?? '') === 'crash') {
            $service->prepareShare($reservation, $template);
            throw new RuntimeException('Crash renderer unexpectedly returned.');
        }

        auth()->guard('web')->setUser($user);
        $request = Request::create('http://contract-stress.test/rezervacije/'.$id.'/ugovor/podijeli', 'POST', server: ['HTTP_ACCEPT' => 'application/json']);
        $response = $kernel->handle($request);
        $payload = json_decode($response->getContent(), true);
        if ($response->getStatusCode() !== 200 || ($payload['signature'] ?? null) !== $reservation->contractAccessSignature()) {
            throw new RuntimeException('Concurrent share failed: '.$response->getStatusCode().' '.$response->getContent());
        }
        $kernel->terminate($request, $response);
        auth()->forgetGuards();
        foreach (['', '&download=1'] as $download) {
            $request = Request::create($payload['url'].$download);
            $response = $kernel->handle($request);
            if ($response->getStatusCode() !== 200 || hash('sha256', $response->getContent()) !== hash('sha256', stressPdf())) {
                throw new RuntimeException('Invalid concurrent response: '.$response->getStatusCode().' for worker '.$workerIndex);
            }
            $kernel->terminate($request, $response);
        }
    }
    echo json_encode(['worker' => $workerIndex, 'shares' => $iterations, 'guest_opens' => $iterations * 2]).PHP_EOL;
    $completed = true;
    exit(0);
}

$processes = [];
$startedAt = microtime(true);
try {
    Artisan::call('migrate', ['--force' => true]);
    Artisan::call('db:seed', ['--class' => RolesSeeder::class, '--force' => true]);
    $user = User::factory()->create();
    $user->assignRole('agent');
    $arrangement = Arrangement::create([
        'sifra' => 'STRESS', 'destinacija' => 'Sarajevo', 'naziv_putovanja' => 'Stress test',
        'opis_putovanja' => 'Isolated concurrent contract test', 'datum_polaska' => '2027-01-01',
        'datum_povratka' => '2027-01-07', 'trajanje_dana' => 7, 'tip_prevoza' => 'bus', 'tip_smjestaja' => 'hotel',
    ]);
    $template = ContractTemplate::create([
        'template_key' => 'stress', 'version' => 1, 'name' => 'Stress contract',
        'html_template' => '<p>{{ contract.number }}</p>', 'is_active' => true, 'subagentski_ugovor' => false,
    ]);
    $ids = [];
    foreach (range(1, 4) as $index) {
        $reservation = Reservation::create([
            'aranzman_id' => $arrangement->id, 'contract_template_id' => $template->id,
            'ime_prezime' => 'Test traveler', 'broj_putnika' => 1, 'status' => 'potvrdjena', 'placanje' => 'placeno',
        ]);
        if ($index <= 2) {
            $path = app(ContractCopyService::class)->stablePath($reservation);
            Storage::disk('local')->put($path, stressPdf());
            // Mix stale existing copies with cold shares that have never stored a PDF.
            $reservation->forceFill(['contract_pdf_path' => $path, 'contract_expires_at' => now()->addDay()])->saveQuietly();
        }
        $ids[] = $reservation->id;
    }
    file_put_contents($root.'/fixture.json', json_encode(['reservations' => $ids, 'template' => $template->id, 'user' => $user->id], JSON_THROW_ON_ERROR));
    $workers = max(2, min(32, (int) ($argv[1] ?? 8)));
    $iterations = max(1, min(1000, (int) ($argv[2] ?? 100)));

    // A worker dying inside generation must release its OS lock and preserve the old copy.
    $crash = new Process([PHP_BINARY, __FILE__, 'crash', $root, '0', '1']);
    $crash->setTimeout(15);
    $crash->run();
    if ($crash->isSuccessful() || ! file_exists($root.'/crash-locked')) {
        throw new RuntimeException('Crash test did not reach the renderer.');
    }
    if (Storage::disk('local')->get(app(ContractCopyService::class)->stablePath(Reservation::findOrFail($ids[0]))) !== stressPdf()) {
        throw new RuntimeException('Worker crash damaged the existing copy.');
    }

    foreach (range(0, $workers - 1) as $index) {
        $process = new Process([PHP_BINARY, __FILE__, 'worker', $root, (string) $index, (string) $iterations]);
        $process->setTimeout(180);
        $process->start();
        $processes[] = $process;
    }
    foreach ($processes as $process) {
        $process->wait();
        if (! $process->isSuccessful()) {
            throw new RuntimeException($process->getOutput().$process->getErrorOutput());
        }
    }
    $renders = file($root.'/renders.log', FILE_IGNORE_NEW_LINES);
    if (count($renders) !== count($ids) || count(array_unique($renders)) !== count($ids)) {
        throw new RuntimeException('Overlapping shares generated duplicate copies.');
    }
    foreach ($ids as $id) {
        $reservation = Reservation::findOrFail($id);
        if (Storage::disk('local')->get($reservation->contract_pdf_path) !== stressPdf()) {
            throw new RuntimeException('Stored PDF is incomplete.');
        }
    }
    if (collect(Storage::disk('local')->allFiles('contracts'))->contains(fn ($file) => str_contains($file, '.tmp'))) {
        throw new RuntimeException('Temporary files were not cleaned up.');
    }
    echo json_encode([
        'passed' => true, 'workers' => $workers, 'shares' => $workers * $iterations,
        'guest_opens' => $workers * $iterations * 2, 'renders' => count($renders), 'crash_recovery' => true,
        'elapsed_seconds' => round(microtime(true) - $startedAt, 2),
    ], JSON_PRETTY_PRINT).PHP_EOL;
    $completed = true;
} finally {
    foreach ($processes as $process) {
        if ($process->isRunning()) {
            $process->stop();
        }
    }
    (new Filesystem)->deleteDirectory($root);
}
