<#
.SYNOPSIS
    Menjalankan uji konkurensi double-booking Smart Clinic dengan beberapa
    worker Laravel sekaligus (race sejati di Windows).

.DESCRIPTION
    `php artisan serve` bawaan hanya memproses satu request pada satu waktu.
    Skrip ini menyalakan N instance server pada port berbeda, lalu
    meneruskan daftar URL tersebut ke booking_race.php sehingga N request
    POST /api/appointments benar-benar dieksekusi bersamaan oleh N proses.

.EXAMPLE
    powershell -ExecutionPolicy Bypass -File .\tests\concurrency\run-windows.ps1

.EXAMPLE
    powershell -ExecutionPolicy Bypass -File .\tests\concurrency\run-windows.ps1 -Concurrency 10 -Cleanup

.EXAMPLE
    # Pakai server yang sudah berjalan (tanpa menyalakan worker baru)
    powershell -ExecutionPolicy Bypass -File .\tests\concurrency\run-windows.ps1 -UseExisting -BaseUrl http://127.0.0.1:8000/api
#>

[CmdletBinding()]
param(
    [ValidateRange(5, 50)]
    [int] $Concurrency = 10,

    [int] $DoctorId = 1,

    [string] $Date = '',

    [int] $FirstPort = 8010,

    [switch] $Cleanup,

    [switch] $NoColor,

    [switch] $KeepWorkers,

    [switch] $UseExisting,

    [string] $BaseUrl = 'http://127.0.0.1:8000/api'
)

$ErrorActionPreference = 'Stop'

$scriptPath = Join-Path $PSScriptRoot 'booking_race.php'
$projectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$backendDir = Join-Path $projectRoot 'backend'
$php = (Get-Command php -ErrorAction SilentlyContinue)

if (-not $php) {
    Write-Host 'ERROR: PHP tidak ditemukan di PATH. Tambahkan C:\xampp\php ke PATH.' -ForegroundColor Red
    exit 1
}

if (-not (Test-Path $scriptPath)) {
    Write-Host "ERROR: Skrip tidak ditemukan: $scriptPath" -ForegroundColor Red
    exit 1
}

function Write-Step([string] $Message) {
    Write-Host ''
    Write-Host ">> $Message" -ForegroundColor Cyan
}

# ---------------------------------------------------------------------------
# Mode 1: langsung tembak server yang sudah berjalan
# ---------------------------------------------------------------------------
if ($UseExisting) {
    Write-Step "Menjalankan uji terhadap server yang sudah berjalan: $BaseUrl"

    $arguments = @(
        $scriptPath,
        "--concurrency=$Concurrency",
        "--doctor-id=$DoctorId",
        "--base-urls=$BaseUrl"
    )

    if ($Date -ne '') { $arguments += "--date=$Date" }
    if ($Cleanup) { $arguments += '--cleanup' }
    if ($NoColor) { $arguments += '--no-color' }

    & $php.Source @arguments
    exit $LASTEXITCODE
}

# ---------------------------------------------------------------------------
# Mode 2: nyalakan N worker Laravel
# ---------------------------------------------------------------------------
$stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$logRoot = Join-Path $env:TEMP "smart-clinic-race-$stamp"
New-Item -ItemType Directory -Force -Path $logRoot | Out-Null

$workers = @()

function Stop-Workers {
    foreach ($worker in $workers) {
        if ($null -eq $worker -or $worker.HasExited) { continue }

        # /T membunuh proses anak (server PHP built-in) juga.
        & taskkill /PID $worker.Id /T /F 2>&1 | Out-Null
    }

    $workers.Clear()
}

try {
    Write-Host '============================================================' -ForegroundColor White
    Write-Host ' SMART CLINIC - UJI KONKURENSI (MULTI-WORKER WINDOWS)' -ForegroundColor White
    Write-Host '============================================================' -ForegroundColor White
    Write-Host "Proyek        : $projectRoot"
    Write-Host "Worker        : $Concurrency proses (port $FirstPort - $($FirstPort + $Concurrency - 1))"
    Write-Host "Log worker    : $logRoot"
    Write-Host "Tanggal uji   : $(if ($Date -ne '') { $Date } else { '(besok, default skrip)' })"

    Write-Step 'Menyalakan worker Laravel...'

    for ($index = 0; $index -lt $Concurrency; $index++) {
        $port = $FirstPort + $index
        $stdout = Join-Path $logRoot "worker-$port.out.log"
        $stderr = Join-Path $logRoot "worker-$port.err.log"

        $process = Start-Process -FilePath $php.Source `
            -ArgumentList @('artisan', 'serve', '--host=127.0.0.1', "--port=$port") `
            -WorkingDirectory $backendDir `
            -WindowStyle Hidden `
            -RedirectStandardOutput $stdout `
            -RedirectStandardError $stderr `
            -PassThru

        $workers += $process
        Write-Host ("   worker {0,2} -> http://127.0.0.1:{1} (PID {2})" -f ($index + 1), $port, $process.Id)
    }

    Write-Step 'Menunggu semua worker siap (GET /api/doctors = 200)...'

    $deadline = (Get-Date).AddSeconds(90)
    $readyPorts = @()

    while ($readyPorts.Count -lt $Concurrency -and (Get-Date) -lt $deadline) {
        $readyPorts = @()

        foreach ($index in 0..($Concurrency - 1)) {
            $port = $FirstPort + $index
            $worker = $workers[$index]

            if ($worker.HasExited) { continue }

            try {
                $response = Invoke-WebRequest -Uri "http://127.0.0.1:$port/api/doctors" `
                    -UseBasicParsing -TimeoutSec 2

                if ($response.StatusCode -eq 200) {
                    $readyPorts += $port
                }
            } catch {
                # Belum siap; ulangi pada putaran berikutnya.
            }
        }

        if ($readyPorts.Count -lt $Concurrency) {
            Start-Sleep -Milliseconds 500
        }
    }

    if ($readyPorts.Count -lt $Concurrency) {
        $failed = $workers | Where-Object { $_.HasExited }

        foreach ($worker in $failed) {
            $errLog = Join-Path $logRoot "worker-$($worker.Id).err.log"
            Write-Host "   PID $($worker.Id) berhenti. Periksa log di $logRoot" -ForegroundColor Yellow
        }

        throw "Hanya $($readyPorts.Count)/$Concurrency worker yang siap dalam 90 detik."
    }

    Write-Host "   Semua $Concurrency worker siap." -ForegroundColor Green

    $baseUrls = (0..($Concurrency - 1) | ForEach-Object {
        "http://127.0.0.1:$($FirstPort + $_)"
    }) -join ','

    Write-Step 'Menembakkan request booking secara bersamaan...'

    $arguments = @(
        $scriptPath,
        "--concurrency=$Concurrency",
        "--doctor-id=$DoctorId",
        "--base-urls=$baseUrls"
    )

    if ($Date -ne '') { $arguments += "--date=$Date" }
    if ($Cleanup) { $arguments += '--cleanup' }
    if ($NoColor) { $arguments += '--no-color' }

    & $php.Source @arguments
    $exitCode = $LASTEXITCODE
}
catch {
    Write-Host ''
    Write-Host "ERROR: $($_.Exception.Message)" -ForegroundColor Red
    $exitCode = 1
}
finally {
    if ($KeepWorkers) {
        Write-Host ''
        Write-Host "Worker dibiarkan hidup (PID: $($workers.Id -join ', '))." -ForegroundColor Yellow
        Write-Host 'Hentikan manual dengan: taskkill /PID <pid> /T /F'
    } else {
        Write-Step 'Menghentikan worker...'
        Stop-Workers
        Write-Host '   Semua worker dihentikan.' -ForegroundColor Green
    }
}

Write-Host ''
Write-Host "Selesai. Exit code: $exitCode" -ForegroundColor $(if ($exitCode -eq 0) { 'Green' } else { 'Red' })
exit $exitCode
