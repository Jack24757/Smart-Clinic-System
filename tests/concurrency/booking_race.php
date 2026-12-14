#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Smart Clinic System — Uji Konkurensi Double-Booking (The 30% Hard Problem)
 * ---------------------------------------------------------------------------
 * Menembakkan N request POST /api/appointments secara bersamaan (default 10)
 * memakai token pasien yang BERBEDA, tetapi schedule_id yang SAMA.
 *
 * Ekspektasi deterministik:
 *   - tepat 1 request  -> HTTP 201 Created
 *   - N-1 request      -> HTTP 409 Conflict
 *   - tabel appointments -> tepat 1 baris untuk schedule_id tersebut
 *
 * Contoh PowerShell:
 *   php .\tests\concurrency\booking_race.php --concurrency=10
 *   powershell -ExecutionPolicy Bypass -File .\tests\concurrency\run-windows.ps1
 *
 * Jalankan `php booking_race.php --help` untuk daftar opsi.
 */
date_default_timezone_set(getenv('APP_TIMEZONE') ?: 'Asia/Jakarta');
error_reporting(E_ALL);
ini_set('display_errors', '1');

const DEFAULT_CONCURRENCY = 10;
const MIN_CONCURRENCY = 5;
const MAX_CONCURRENCY = 50;
const TEST_PASSWORD = 'Concurrency#2026';

/* -------------------------------------------------------------------------
 * 1. Opsi CLI
 * ---------------------------------------------------------------------- */

$options = parseOptions($argv);

if (isset($options['help'])) {
    printUsage();
    exit(0);
}

$useColor = ! isset($options['no_color'])
    && getenv('NO_COLOR') === false
    && function_exists('stream_isatty')
    && @stream_isatty(STDOUT);

$concurrency = filter_var(
    $options['concurrency'] ?? DEFAULT_CONCURRENCY,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => MIN_CONCURRENCY, 'max_range' => MAX_CONCURRENCY]]
);

if ($concurrency === false) {
    fail(sprintf(
        'Nilai --concurrency harus bilangan bulat %d-%d.',
        MIN_CONCURRENCY,
        MAX_CONCURRENCY
    ));
}

$doctorId = filter_var($options['doctor_id'] ?? 1, FILTER_VALIDATE_INT);

if ($doctorId === false || $doctorId < 1) {
    fail('Nilai --doctor-id harus bilangan bulat positif.');
}

$requestedDate = $options['date'] ?? null;

if ($requestedDate !== null) {
    $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $requestedDate);

    if ($parsedDate === false || $parsedDate->format('Y-m-d') !== $requestedDate) {
        fail('Nilai --date harus berformat YYYY-MM-DD.');
    }

    if ($parsedDate < new DateTimeImmutable('today')) {
        fail('Nilai --date tidak boleh di masa lalu.');
    }

    $requestedDate = $parsedDate->format('Y-m-d');
} else {
    $requestedDate = (new DateTimeImmutable('tomorrow'))->format('Y-m-d');
}

$baseUrls = resolveBaseUrls($options);
$receptionistEmail = (string) ($options['receptionist_email'] ?? 'resepsionis@smartclinic.test');
$receptionistPassword = (string) ($options['receptionist_password'] ?? 'password');
$runId = 'race-'.date('Ymd-His').'-'.bin2hex(random_bytes(3));
$backendDir = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'backend';

/* -------------------------------------------------------------------------
 * 2. Header
 * ---------------------------------------------------------------------- */

$pdo = connectDatabase($backendDir);

echo tint('============================================================', '1').PHP_EOL;
echo tint(' SMART CLINIC — UJI KONKURENSI DOUBLE-BOOKING', '1').PHP_EOL;
echo tint('============================================================', '1').PHP_EOL;
echo sprintf('Waktu uji        : %s (%s)%s', date('Y-m-d H:i:s'), date_default_timezone_get(), PHP_EOL);
echo sprintf('Run ID           : %s%s', $runId, PHP_EOL);
echo sprintf('API endpoint     : %s%s', implode(', ', $baseUrls), PHP_EOL);
echo sprintf('Jumlah request   : %d (paralel)%s', $concurrency, PHP_EOL);
echo sprintf('Akun pasien      : %d akun berbeda (pool concurrency.patient*)%s', $concurrency, PHP_EOL);
echo sprintf('Dokter / tanggal : dokter_id=%d, tanggal=%s%s', $doctorId, $requestedDate, PHP_EOL);
echo sprintf('Database         : %s%s', describeDatabase($pdo), PHP_EOL);
echo str_repeat('-', 60).PHP_EOL;

foreach ($baseUrls as $baseUrl) {
    $probe = httpJson('GET', $baseUrl.'/doctors');

    if ($probe['status'] !== 200) {
        fail(sprintf(
            'Endpoint %s tidak siap (HTTP %d). Jalankan backend lebih dulu.%s%s',
            $baseUrl,
            $probe['status'],
            $probe['error'] !== null ? ' Error: '.$probe['error'] : '',
            $probe['raw'] !== '' ? ' Body: '.mb_substr($probe['raw'], 0, 300) : ''
        ));
    }
}

echo tint('✓ Semua endpoint API merespons HTTP 200.', '32').PHP_EOL;

/* -------------------------------------------------------------------------
 * 3. Siapkan resepsionis, pasien uji, dan slot jadwal
 * ---------------------------------------------------------------------- */

$receptionistToken = loginOrFail($baseUrls[0], $receptionistEmail, $receptionistPassword, 'resepsionis');

echo sprintf('%s Menyiapkan %d akun pasien uji...%s', tint('›', '36'), $concurrency, PHP_EOL);
$patients = provisionPatients($baseUrls[0], $concurrency);
echo tint('✓ Akun pasien siap (token berbeda untuk setiap akun).', '32').PHP_EOL;

echo sprintf('%s Membuat slot jadwal uji yang masih kosong...%s', tint('›', '36'), PHP_EOL);
$schedule = createFreshSchedule(
    $baseUrls[0],
    $receptionistToken,
    $doctorId,
    $requestedDate
);

if ($schedule === null) {
    fail('Gagal membuat slot jadwal uji. Periksa kredensial resepsionis dan ketersediaan dokter.');
}

$scheduleId = (int) $schedule['id'];

echo sprintf(
    '%s Slot uji: schedule_id=%d, dokter_id=%d, %s %s-%s, status=%s%s',
    tint('✓', '32'),
    $scheduleId,
    (int) $schedule['doctor_id'],
    $schedule['schedule_date'],
    $schedule['start_time'],
    $schedule['end_time'],
    $schedule['status'],
    PHP_EOL
);

$before = fetchScheduleState($pdo, $scheduleId);

if ($before['total'] !== 0) {
    fail(sprintf(
        'Slot uji sudah memiliki %d appointment sebelum pengujian. Jalankan dengan --cleanup atau pilih --date lain.',
        $before['total']
    ));
}

/* -------------------------------------------------------------------------
 * 4. Tembakkan request secara bersamaan
 * ---------------------------------------------------------------------- */

echo str_repeat('-', 60).PHP_EOL;
echo tint(sprintf('Menembakkan %d request POST /api/appointments secara bersamaan...', $concurrency), '1').PHP_EOL;
echo str_repeat('-', 60).PHP_EOL;

$run = fireConcurrentBookings(
    $patients,
    $baseUrls,
    $scheduleId,
    $runId
);

$results = $run['results'];
$statusCounts = [];
$errorCodeCounts = [];
$networkErrors = 0;

foreach ($results as $result) {
    $statusCounts[$result['status']] = ($statusCounts[$result['status']] ?? 0) + 1;

    if ($result['status'] === 0) {
        $networkErrors++;
    }

    $code = $result['json']['error_code'] ?? null;

    if (is_string($code) && $code !== '') {
        $errorCodeCounts[$code] = ($errorCodeCounts[$code] ?? 0) + 1;
    }
}

printRequestResults($results);

echo str_repeat('-', 60).PHP_EOL;

$sumRequestSeconds = array_sum(array_map(
    static fn (array $result): float => (float) $result['time'],
    $results
));
$parallelismFactor = $run['wall_seconds'] > 0
    ? $sumRequestSeconds / $run['wall_seconds']
    : 0.0;

echo sprintf(
    'Spread enqueue handle   : %s ms (semua request dilepas dalam satu gelombang)%s',
    number_format($run['spread_us'] / 1000, 3, ',', '.'),
    PHP_EOL
);
echo sprintf(
    'Total wall-clock        : %s detik%s',
    number_format($run['wall_seconds'], 3, ',', '.'),
    PHP_EOL
);
echo sprintf(
    'Jumlah waktu per request: %s detik%s',
    number_format($sumRequestSeconds, 3, ',', '.'),
    PHP_EOL
);
echo sprintf(
    'Faktor paralelisme      : %.1fx (sum/wall-clock; 1x = serial)%s',
    $parallelismFactor,
    PHP_EOL
);
echo sprintf(
    'Respons per status     : %s%s',
    implode(', ', array_map(
        static fn (int $status): string => ($status === 0 ? 'NETWORK_ERROR' : 'HTTP '.$status).'='.$statusCounts[$status],
        array_keys($statusCounts)
    )),
    PHP_EOL
);
echo sprintf(
    'Distribusi error_code  : %s%s',
    $errorCodeCounts === []
        ? '-'
        : implode(', ', array_map(
            static fn (string $code): string => $code.'='.$errorCodeCounts[$code],
            array_keys($errorCodeCounts)
        )),
    PHP_EOL
);

/* -------------------------------------------------------------------------
 * 5. Verifikasi database
 * ---------------------------------------------------------------------- */

$after = fetchScheduleState($pdo, $scheduleId);
$winner = null;

foreach ($results as $result) {
    if ($result['status'] === 201) {
        $winner = $result;
        break;
    }
}

echo str_repeat('-', 60).PHP_EOL;
echo tint('VERIFIKASI DATABASE', '1').PHP_EOL;
echo str_repeat('-', 60).PHP_EOL;
echo sprintf('Baris appointment untuk schedule_id=%d : %d%s', $scheduleId, $after['total'], PHP_EOL);
echo sprintf('Baris appointment aktif (non-CANCELLED): %d%s', $after['active'], PHP_EOL);
echo sprintf('Status slot jadwal                     : %s%s', $after['slot_status'] ?? 'TIDAK ADA', PHP_EOL);

if ($after['rows'] !== []) {
    echo PHP_EOL.tint('Isi tabel appointments untuk slot ini:', '1').PHP_EOL;

    foreach ($after['rows'] as $row) {
        echo sprintf(
            '  id=%d | booking_code=%s | patient_id=%d | status=%s | created_at=%s%s',
            $row['id'],
            $row['booking_code'],
            $row['patient_id'],
            $row['status'],
            $row['created_at'],
            PHP_EOL
        );
    }
}

/* -------------------------------------------------------------------------
 * 6. Putusan
 * ---------------------------------------------------------------------- */

$count201 = $statusCounts[201] ?? 0;
$count409 = $statusCounts[409] ?? 0;
$winnerPatientMatches = $winner !== null
    && count($after['rows']) === 1
    && (int) $after['rows'][0]['patient_id'] === (int) $winner['patient_id'];

$checks = [
    'Tepat 1 request berhasil (HTTP 201)' => $count201 === 1,
    'Sisanya ditolak (HTTP 409)' => $count409 === $concurrency - 1,
    'Tidak ada kegagalan jaringan' => $networkErrors === 0,
    'Hanya 1 baris appointment tersimpan' => $after['total'] === 1,
    'Hanya 1 appointment aktif' => $after['active'] === 1,
    'Slot jadwal berubah menjadi BOOKED' => $after['slot_status'] === 'BOOKED',
    'Pasien pemenang cocok dengan baris database' => $winnerPatientMatches,
];

echo PHP_EOL.str_repeat('=', 60).PHP_EOL;

$allPassed = true;

foreach ($checks as $label => $passed) {
    echo sprintf(
        '%s %s%s',
        $passed ? tint('[PASS]', '32') : tint('[FAIL]', '31'),
        $label,
        PHP_EOL
    );

    if (! $passed) {
        $allPassed = false;
    }
}

echo str_repeat('=', 60).PHP_EOL;

if ($allPassed) {
    echo tint('HASIL: LOLOS — anti double-booking bekerja secara deterministik.', '32').PHP_EOL;
    echo sprintf(
        'Pemenang: %s (booking_code=%s, HTTP 201)%s',
        $winner['patient_email'] ?? '-',
        $winner['booking_code'] ?? '-',
        PHP_EOL
    );
} else {
    echo tint('HASIL: GAGAL — periksa transaksi/locking pada AppointmentService.', '31').PHP_EOL;
}

/* -------------------------------------------------------------------------
 * 7. Cleanup opsional
 * ---------------------------------------------------------------------- */

if (isset($options['cleanup'])) {
    echo PHP_EOL.tint('Cleanup: menghapus appointment + slot jadwal uji...', '33').PHP_EOL;

    cleanupTestSchedule($pdo, $scheduleId);

    echo tint('✓ Cleanup selesai. Akun pool pasien uji tetap disimpan untuk run berikutnya.', '33').PHP_EOL;
} else {
    echo PHP_EOL.'Data uji dibiarkan agar dapat diperiksa. Hapus dengan --cleanup pada run berikutnya.'.PHP_EOL;
}

echo PHP_EOL.sprintf('Selesai. Exit code: %d%s', $allPassed ? 0 : 1, PHP_EOL);

exit($allPassed ? 0 : 1);

/* =========================================================================
 * Helper functions
 * ====================================================================== */

/**
 * @param  array<int, string>  $argv
 * @return array<string, mixed>
 */
function parseOptions(array $argv): array
{
    $options = [];

    foreach (array_slice($argv, 1) as $argument) {
        if ($argument === '--help' || $argument === '-h') {
            $options['help'] = true;

            continue;
        }

        if (! str_starts_with($argument, '--')) {
            fwrite(STDERR, 'Argumen tidak dikenal: '.$argument.PHP_EOL);
            printUsage();
            exit(1);
        }

        $argument = substr($argument, 2);

        if (str_contains($argument, '=')) {
            [$key, $value] = explode('=', $argument, 2);
        } else {
            $key = $argument;
            $value = true;
        }

        $options[str_replace('-', '_', $key)] = $value;
    }

    return $options;
}

function printUsage(): void
{
    $usage = <<<'TXT'
Smart Clinic System — Uji Konkurensi Double-Booking

Penggunaan:
  php tests/concurrency/booking_race.php [opsi]

Opsi:
  --concurrency=N            Jumlah request paralel (5-50, default 10)
  --base-url=URL             Satu endpoint API (default http://127.0.0.1:8000/api)
  --base-urls=URL1,URL2,...  Beberapa endpoint (round-robin, untuk multi-worker)
  --doctor-id=N              ID dokter yang diuji (default 1)
  --date=YYYY-MM-DD          Tanggal slot uji (default besok)
  --receptionist-email=...   Email resepsionis (default dari seeder)
  --receptionist-password=.. Password resepsionis (default: password)
  --cleanup                  Hapus appointment + slot uji setelah verifikasi
  --no-color                 Matikan warna ANSI
  --help                     Tampilkan bantuan ini

Contoh PowerShell:
  # 1 worker (cukup untuk membuktikan constraint DB, tetapi server
  # php artisan serve di Windows memproses request secara berurutan)
  php .\tests\concurrency\booking_race.php --concurrency=10

  # Race sejati di Windows: helper menyalakan 10 worker Laravel
  powershell -ExecutionPolicy Bypass -File .\tests\concurrency\run-windows.ps1

Kode keluar: 0 = semua kriteria lolos, 1 = ada kegagalan.

TXT;

    echo $usage.PHP_EOL;
}

/**
 * @param  array<string, mixed>  $options
 * @return array<int, string>
 */
function resolveBaseUrls(array $options): array
{
    $raw = null;

    if (! empty($options['base_urls'])) {
        $raw = (string) $options['base_urls'];
    } elseif (! empty($options['base_url'])) {
        $raw = (string) $options['base_url'];
    } elseif (getenv('CONCURRENCY_BASE_URL') !== false) {
        $raw = (string) getenv('CONCURRENCY_BASE_URL');
    }

    if ($raw === null || trim($raw) === '') {
        $urls = ['http://127.0.0.1:8000/api'];
    } else {
        $urls = array_values(array_filter(array_map('trim', explode(',', $raw))));
    }

    if ($urls === []) {
        fail('Daftar --base-urls kosong.');
    }

    $normalized = [];

    foreach ($urls as $url) {
        if (! preg_match('#^https?://#i', $url)) {
            fail('URL API harus diawali http:// atau https://: '.$url);
        }

        $url = rtrim($url, '/');

        if (! preg_match('#/api$#i', $url)) {
            $url .= '/api';
        }

        $normalized[] = $url;
    }

    return array_values(array_unique($normalized));
}

function connectDatabase(string $backendDir): PDO
{
    $env = loadEnvFile($backendDir.DIRECTORY_SEPARATOR.'.env');
    $driver = getenv('DB_CONNECTION') ?: ($env['DB_CONNECTION'] ?? 'mysql');

    if ($driver !== 'mysql') {
        fail(sprintf(
            'Skrip ini memverifikasi database MySQL. DB_CONNECTION saat ini "%s".',
            $driver
        ));
    }

    $host = getenv('DB_HOST') ?: ($env['DB_HOST'] ?? '127.0.0.1');
    $port = getenv('DB_PORT') ?: ($env['DB_PORT'] ?? '3306');
    $database = getenv('DB_DATABASE') ?: ($env['DB_DATABASE'] ?? 'smart_clinic');
    $username = getenv('DB_USERNAME') ?: ($env['DB_USERNAME'] ?? 'root');
    $password = getenv('DB_PASSWORD');
    $password = $password === false ? ($env['DB_PASSWORD'] ?? '') : $password;

    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $database);

    try {
        return new PDO($dsn, $username, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 5,
        ]);
    } catch (PDOException $exception) {
        fail(sprintf(
            'Tidak dapat terhubung ke database "%s" di %s:%s.%sPastikan MySQL XAMPP berjalan dan .env backend benar.%sDetail: %s',
            $database,
            $host,
            $port,
            PHP_EOL,
            PHP_EOL,
            $exception->getMessage()
        ));
    }
}

/**
 * @return array<string, string>
 */
function loadEnvFile(string $path): array
{
    if (! is_file($path)) {
        return [];
    }

    $values = [];
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];

    foreach ($lines as $line) {
        $line = trim($line);

        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }

        $separator = strpos($line, '=');

        if ($separator === false) {
            continue;
        }

        $key = trim(substr($line, 0, $separator));
        $value = trim(substr($line, $separator + 1));

        if ($value !== '' && $value[0] === '"' && str_ends_with($value, '"')) {
            $value = substr($value, 1, -1);
        } elseif ($value !== '' && $value[0] === "'" && str_ends_with($value, "'")) {
            $value = substr($value, 1, -1);
        }

        $values[$key] = $value;
    }

    return $values;
}

/**
 * @return array{status: int, json: array<string, mixed>|null, raw: string, error: string|null, time: float}
 */
function httpJson(string $method, string $url, ?array $payload = null, ?string $token = null): array
{
    $headers = ['Accept: application/json'];

    if ($token !== null) {
        $headers[] = 'Authorization: Bearer '.$token;
    }

    $options = [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_FOLLOWLOCATION => false,
    ];

    if ($payload !== null) {
        $headers[] = 'Content-Type: application/json';
        $options[CURLOPT_POSTFIELDS] = json_encode(
            $payload,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
    }

    $options[CURLOPT_HTTPHEADER] = $headers;

    $handle = curl_init();
    curl_setopt_array($handle, $options);
    $raw = curl_exec($handle);
    $error = $raw === false ? curl_error($handle) : null;
    $status = $raw === false ? 0 : (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    $time = (float) curl_getinfo($handle, CURLINFO_TOTAL_TIME);
    // PHP >= 8.0 membebaskan handle otomatis; curl_close() deprecated di 8.5.

    if ($raw === false) {
        $raw = '';
    }

    $json = $raw !== '' ? json_decode($raw, true) : null;

    return [
        'status' => $status,
        'json' => is_array($json) ? $json : null,
        'raw' => $raw,
        'error' => $error,
        'time' => $time,
    ];
}

function loginOrFail(string $baseUrl, string $email, string $password, string $label): string
{
    $response = httpJson('POST', $baseUrl.'/auth/login', [
        'email' => $email,
        'password' => $password,
    ]);

    $token = $response['json']['data']['token'] ?? null;

    if ($response['status'] !== 200 || ! is_string($token) || $token === '') {
        fail(sprintf(
            'Login %s gagal (HTTP %d). Periksa kredensial/seed database.%sPesan: %s%s',
            $label,
            $response['status'],
            PHP_EOL,
            $response['json']['message'] ?? $response['error'] ?? '-',
            PHP_EOL
        ));
    }

    return $token;
}

/**
 * @return array<int, array{index: int, email: string, token: string, patient_id: int, mode: string}>
 */
function provisionPatients(string $baseUrl, int $count): array
{
    $patients = [];

    for ($index = 1; $index <= $count; $index++) {
        $email = sprintf('concurrency.patient%02d@smartclinic.test', $index);
        $payload = [
            'name' => sprintf('Concurrency Patient %02d', $index),
            'email' => $email,
            'password' => TEST_PASSWORD,
            'nik' => sprintf('9999%012d', $index),
            'date_of_birth' => '1990-01-01',
            'phone' => sprintf('08120000%04d', $index),
            'insurance_type' => 'UMUM',
            'insurance_number' => null,
        ];

        $registration = httpJson('POST', $baseUrl.'/auth/register', $payload);
        $mode = 'register';

        if ($registration['status'] === 201) {
            $data = $registration['json']['data'] ?? [];
        } else {
            $mode = 'login';
            $login = httpJson('POST', $baseUrl.'/auth/login', [
                'email' => $email,
                'password' => TEST_PASSWORD,
            ]);

            if ($login['status'] !== 200) {
                fail(sprintf(
                    'Gagal menyiapkan pasien uji #%d (%s).%sRegister: HTTP %d %s%sLogin: HTTP %d %s%s'.
                    'Jika akun lama memakai password berbeda, hapus akun concurrency.patient* lalu ulangi.',
                    $index,
                    $email,
                    PHP_EOL,
                    $registration['status'],
                    $registration['json']['message'] ?? $registration['error'] ?? '-',
                    PHP_EOL,
                    $login['status'],
                    $login['json']['message'] ?? $login['error'] ?? '-',
                    PHP_EOL
                ));
            }

            $data = $login['json']['data'] ?? [];
        }

        $token = $data['token'] ?? null;
        $patientId = $data['user']['patient']['id'] ?? null;

        if (! is_string($token) || $token === '' || $patientId === null) {
            fail(sprintf('Respons akun pasien uji #%d tidak lengkap (token/patient_id).', $index));
        }

        $patients[] = [
            'index' => $index,
            'email' => $email,
            'token' => $token,
            'patient_id' => (int) $patientId,
            'mode' => $mode,
        ];
    }

    return $patients;
}

/**
 * Membuat slot yang masih kosong. Jika tanggal penuh, coba hari berikutnya.
 *
 * @return array{id: int, doctor_id: int, schedule_date: string, start_time: string, end_time: string, status: string}|null
 */
function createFreshSchedule(
    string $baseUrl,
    string $receptionistToken,
    int $doctorId,
    string $startDate
): ?array {
    $timeSlots = buildTimeSlots();
    $lastError = 'tidak ada slot yang dapat dibuat';
    $baseDate = new DateTimeImmutable($startDate);

    for ($dayOffset = 0; $dayOffset <= 7; $dayOffset++) {
        $date = $baseDate->modify('+'.$dayOffset.' day')->format('Y-m-d');
        $offset = random_int(0, max(0, count($timeSlots) - 1));
        $rotated = array_merge(
            array_slice($timeSlots, $offset),
            array_slice($timeSlots, 0, $offset)
        );

        foreach ($rotated as [$startTime, $endTime]) {
            $response = httpJson('POST', $baseUrl.'/schedules', [
                'doctor_id' => $doctorId,
                'schedule_date' => $date,
                'start_time' => $startTime,
                'end_time' => $endTime,
                'status' => 'AVAILABLE',
            ], $receptionistToken);

            if ($response['status'] === 201) {
                /** @var array<string, mixed> $schedule */
                $schedule = $response['json']['data'];

                return [
                    'id' => (int) $schedule['id'],
                    'doctor_id' => (int) $schedule['doctor_id'],
                    'schedule_date' => (string) $schedule['schedule_date'],
                    'start_time' => (string) $schedule['start_time'],
                    'end_time' => (string) $schedule['end_time'],
                    'status' => (string) $schedule['status'],
                ];
            }

            if ($response['status'] === 409 || $response['status'] === 422) {
                $lastError = (string) ($response['json']['message'] ?? $response['error'] ?? 'konflik');

                continue;
            }

            $lastError = sprintf(
                'HTTP %d: %s',
                $response['status'],
                $response['json']['message'] ?? $response['error'] ?? 'respons tidak dikenal'
            );
            break;
        }
    }

    fwrite(STDERR, tint('Gagal membuat slot jadwal: '.$lastError, '31').PHP_EOL);

    return null;
}

/**
 * @return array<int, array{0: string, 1: string}>
 */
function buildTimeSlots(): array
{
    $slots = [];

    for ($minutes = 8 * 60; $minutes + 30 <= 20 * 60; $minutes += 30) {
        $slots[] = [
            sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60),
            sprintf('%02d:%02d', intdiv($minutes + 30, 60), ($minutes + 30) % 60),
        ];
    }

    return $slots;
}

/**
 * @param  array<int, array{index: int, email: string, token: string, patient_id: int, mode: string}>  $patients
 * @param  array<int, string>  $baseUrls
 * @return array{
 *     results: array<int, array<string, mixed>>,
 *     spread_us: float,
 *     wall_seconds: float
 * }
 */
function fireConcurrentBookings(array $patients, array $baseUrls, int $scheduleId, string $runId): array
{
    $multi = curl_multi_init();

    if (defined('CURLMOPT_MAX_TOTAL_CONNECTIONS')) {
        curl_multi_setopt($multi, CURLMOPT_MAX_TOTAL_CONNECTIONS, count($patients));
    }

    $handles = [];
    $enqueuedAt = [];
    $results = [];
    $baseUrlCount = count($baseUrls);

    foreach ($patients as $position => $patient) {
        $baseUrl = $baseUrls[$position % $baseUrlCount];
        $url = $baseUrl.'/appointments';
        $payload = [
            'schedule_id' => $scheduleId,
            'notes' => sprintf('%s pasien=%02d', $runId, $patient['index']),
        ];

        $handle = curl_init();
        curl_setopt_array($handle, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_SLASHES),
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
                'Content-Type: application/json',
                'Authorization: Bearer '.$patient['token'],
            ],
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_FOLLOWLOCATION => false,
        ]);

        curl_multi_add_handle($multi, $handle);
        $handles[$position] = $handle;
        $enqueuedAt[$position] = hrtime(true);

        $results[$position] = [
            'request_no' => $position + 1,
            'patient_email' => $patient['email'],
            'patient_id' => $patient['patient_id'],
            'url' => $url,
            'status' => 0,
            'json' => null,
            'raw' => '',
            'error' => null,
            'time' => 0.0,
            'booking_code' => null,
        ];
    }

    $spreadUs = (max($enqueuedAt) - min($enqueuedAt)) / 1000.0;
    $startedAt = hrtime(true);

    do {
        $multiStatus = curl_multi_exec($multi, $running);

        if ($running && $multiStatus === CURLM_OK) {
            if (curl_multi_select($multi, 0.05) === -1) {
                usleep(1000);
            }
        }
    } while ($running && $multiStatus === CURLM_OK);

    $wallSeconds = (hrtime(true) - $startedAt) / 1_000_000_000;

    foreach ($handles as $position => $handle) {
        $raw = curl_multi_getcontent($handle);
        $error = curl_error($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $time = (float) curl_getinfo($handle, CURLINFO_TOTAL_TIME);
        $json = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;

        $results[$position]['status'] = $status;
        $results[$position]['json'] = is_array($json) ? $json : null;
        $results[$position]['raw'] = is_string($raw) ? $raw : '';
        $results[$position]['error'] = $error !== '' ? $error : null;
        $results[$position]['time'] = $time;
        $results[$position]['booking_code'] = is_array($json)
            ? ($json['data']['booking_code'] ?? null)
            : null;

        curl_multi_remove_handle($multi, $handle);
    }

    curl_multi_close($multi);

    ksort($results);

    return [
        'results' => $results,
        'spread_us' => $spreadUs,
        'wall_seconds' => $wallSeconds,
    ];
}

/**
 * @param  array<int, array<string, mixed>>  $results
 */
function printRequestResults(array $results): void
{
    foreach ($results as $result) {
        $status = (int) $result['status'];
        $statusText = statusLabel($status);
        $color = match (true) {
            $status === 201 => '32',
            $status === 409 => '31',
            $status === 0 => '31',
            default => '33',
        };

        $code = $result['json']['error_code'] ?? null;

        echo sprintf(
            '#%02d %s | pasien=%s | %.3f s%s%s',
            $result['request_no'],
            tint(str_pad($statusText, 16), $color),
            $result['patient_email'],
            $result['time'],
            is_string($code) && $code !== '' ? ' | error_code='.$code : '',
            PHP_EOL
        );

        if (is_string($result['booking_code']) && $result['booking_code'] !== '') {
            echo '     booking_code='.$result['booking_code'].PHP_EOL;
        }

        if ($result['error'] !== null) {
            echo '     curl_error='.$result['error'].PHP_EOL;
        }

        $json = $result['json'];

        if ($json === null) {
            $raw = trim((string) $result['raw']);
            echo '     JSON: (tidak valid) '.mb_substr($raw, 0, 500).PHP_EOL;
        } else {
            echo '     JSON: '.json_encode(
                $json,
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            ).PHP_EOL;
        }
    }
}

function statusLabel(int $status): string
{
    return match ($status) {
        0 => 'NETWORK ERROR',
        200 => 'HTTP 200 OK',
        201 => 'HTTP 201 Created',
        401 => 'HTTP 401 Unauthorized',
        403 => 'HTTP 403 Forbidden',
        409 => 'HTTP 409 Conflict',
        422 => 'HTTP 422 Unprocessable',
        500 => 'HTTP 500 Server Error',
        default => 'HTTP '.$status,
    };
}

/**
 * @return array{
 *     total: int,
 *     active: int,
 *     slot_status: string|null,
 *     rows: array<int, array<string, mixed>>
 * }
 */
function fetchScheduleState(PDO $pdo, int $scheduleId): array
{
    $slotStatement = $pdo->prepare('SELECT status FROM doctor_schedules WHERE id = ?');
    $slotStatement->execute([$scheduleId]);
    $slotStatus = $slotStatement->fetchColumn();

    $rowsStatement = $pdo->prepare(
        'SELECT id, booking_code, patient_id, status, created_at
         FROM appointments
         WHERE schedule_id = ?
         ORDER BY id'
    );
    $rowsStatement->execute([$scheduleId]);
    $rows = $rowsStatement->fetchAll();

    $activeStatement = $pdo->prepare(
        "SELECT COUNT(*) FROM appointments WHERE schedule_id = ? AND status <> 'CANCELLED'"
    );
    $activeStatement->execute([$scheduleId]);

    return [
        'total' => count($rows),
        'active' => (int) $activeStatement->fetchColumn(),
        'slot_status' => is_string($slotStatus) ? $slotStatus : null,
        'rows' => $rows,
    ];
}

function cleanupTestSchedule(PDO $pdo, int $scheduleId): void
{
    $pdo->beginTransaction();

    try {
        $pdo->prepare('DELETE FROM appointments WHERE schedule_id = ?')->execute([$scheduleId]);
        $pdo->prepare('DELETE FROM doctor_schedules WHERE id = ?')->execute([$scheduleId]);
        $pdo->commit();
    } catch (Throwable $exception) {
        $pdo->rollBack();
        fwrite(STDERR, tint('Cleanup gagal: '.$exception->getMessage(), '31').PHP_EOL);
    }
}

function describeDatabase(PDO $pdo): string
{
    try {
        return sprintf(
            '%s @ %s (user=%s)',
            (string) $pdo->query('SELECT DATABASE()')->fetchColumn(),
            (string) $pdo->query('SELECT @@hostname')->fetchColumn(),
            (string) $pdo->query('SELECT SUBSTRING_INDEX(USER(), "@", 1)')->fetchColumn()
        );
    } catch (Throwable) {
        return 'MySQL';
    }
}

function tint(string $text, string $colorCode): string
{
    global $useColor;

    if (! $useColor) {
        return $text;
    }

    return "\033[".$colorCode.'m'.$text."\033[0m";
}

/**
 * @return never
 */
function fail(string $message): void
{
    fwrite(STDERR, PHP_EOL.tint('ERROR: '.$message, '31').PHP_EOL);
    exit(1);
}
