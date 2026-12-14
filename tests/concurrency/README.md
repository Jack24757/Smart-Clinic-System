# Uji Konkurensi Double-Booking (The 30% Hard Problem)

Folder ini membuktikan bahwa **satu slot jadwal tidak bisa dipesan dua kali**,
bahkan ketika banyak pasien menekan tombol booking pada milidetik yang sama.

| Berkas | Fungsi |
| --- | --- |
| `booking_race.php` | Penembak request paralel (PHP multi-cURL) + verifikasi database |
| `run-windows.ps1` | Helper Windows: menyalakan N worker Laravel lalu menjalankan uji |
| `README.md` | Dokumen ini |

## Apa yang diuji

1. Menyiapkan **N akun pasien berbeda** (default 10) dengan token Sanctum masing-masing.
2. Membuat **satu slot jadwal kosong** lewat akun resepsionis.
3. Menembakkan **N request `POST /api/appointments`** sekaligus ke slot yang sama
   (`schedule_id`, dokter, tanggal, dan jam identik) memakai `curl_multi_*`.
4. Mencetak status HTTP dan body JSON **setiap** request.
5. Memeriksa langsung ke MySQL: jumlah baris `appointments` untuk slot tersebut.

Kriteria lulus bersifat deterministik:

- tepat **1** request menghasilkan `201 Created`;
- **N-1** request menghasilkan `409 Conflict` dengan `error_code=SLOT_ALREADY_BOOKED`;
- tabel `appointments` hanya berisi **1 baris** untuk slot itu;
- status slot berubah menjadi `BOOKED`;
- pasien pemenang sama dengan baris yang tersimpan.

## Prasyarat

- MySQL XAMPP berjalan (default `127.0.0.1:3306`).
- Backend sudah dimigrasi & di-seed (`php artisan migrate --seed`), dan `backend/.env`
  berisi kredensial database yang benar.
- `php` tersedia di `PATH` (XAMPP: `C:\xampp\php`) dengan ekstensi `curl` dan `pdo_mysql`.
- Dijalankan dari root proyek: `C:\xampp\htdocs\smart-clinic-system`.

Cek cepat:

```powershell
cd C:\xampp\htdocs\smart-clinic-system
php -m | Select-String 'curl|pdo_mysql'
```

## Cara menjalankan (Windows PowerShell)

### A. Race sejati — beberapa worker (disarankan untuk demo)

`php artisan serve` di Windows memproses request secara **berurutan**. Helper
`run-windows.ps1` menyalakan 10 instance Laravel di port `8010`–`8019`, sehingga
10 request benar-benar dieksekusi oleh 10 proses sekaligus.

```powershell
cd C:\xampp\htdocs\smart-clinic-system

powershell -ExecutionPolicy Bypass -File .\tests\concurrency\run-windows.ps1 `
    -Concurrency 10 -Cleanup
```

Helper akan otomatis:
menyalakan worker → menunggu semuanya siap → menjalankan uji → mematikan worker.

### B. Satu server yang sudah berjalan

Jika API sudah aktif di port 8000:

```powershell
cd C:\xampp\htdocs\smart-clinic-system
php .\tests\concurrency\booking_race.php --concurrency=10 --cleanup
```

Atau lewat helper:

```powershell
powershell -ExecutionPolicy Bypass -File .\tests\concurrency\run-windows.ps1 `
    -UseExisting -BaseUrl http://127.0.0.1:8000/api -Concurrency 10 -Cleanup
```

> Mode B tetap membuktikan kebenaran (1×201, sisanya 409, 1 baris DB), tetapi
> karena server bawaan serial, ia tidak menguji kontensi lock antar-proses.
> Gunakan mode A saat presentasi.

## Opsi `booking_race.php`

| Opsi | Default | Keterangan |
| --- | --- | --- |
| `--concurrency=N` | `10` | Jumlah request paralel (5–50) |
| `--base-url=URL` | `http://127.0.0.1:8000/api` | Satu endpoint API |
| `--base-urls=URL1,URL2,...` | – | Banyak endpoint (round-robin) |
| `--doctor-id=N` | `1` | Dokter yang diuji |
| `--date=YYYY-MM-DD` | besok | Tanggal slot uji |
| `--receptionist-email=...` | `resepsionis@smartclinic.test` | Akun pembuat slot |
| `--receptionist-password=...` | `password` | Password resepsionis |
| `--cleanup` | mati | Hapus appointment + slot uji setelah verifikasi |
| `--no-color` | mati | Matikan warna ANSI |
| `--help` | – | Tampilkan bantuan |

Opsi `run-windows.ps1`: `-Concurrency`, `-DoctorId`, `-Date`, `-FirstPort`,
`-Cleanup`, `-NoColor`, `-KeepWorkers`, `-UseExisting`, `-BaseUrl`.

## Contoh output

```
✓ Slot uji: schedule_id=31, dokter_id=1, 2026-11-27 17:00-17:30, status=AVAILABLE
------------------------------------------------------------
Menembakkan 10 request POST /api/appointments secara bersamaan...
------------------------------------------------------------
#01 HTTP 409 Conflict | pasien=concurrency.patient01@... | 0.133 s | error_code=SLOT_ALREADY_BOOKED
...
#09 HTTP 201 Created | pasien=concurrency.patient09@... | 0.121 s
     booking_code=CLN-20261126-001
...
#10 HTTP 409 Conflict | pasien=concurrency.patient10@... | 0.122 s | error_code=SLOT_ALREADY_BOOKED
------------------------------------------------------------
Spread enqueue handle   : 0,064 ms (semua request dilepas dalam satu gelombang)
Total wall-clock        : 0,134 detik
Jumlah waktu per request: 1,231 detik
Faktor paralelisme      : 9.2x (sum/wall-clock; 1x = serial)
Respons per status     : HTTP 409=9, HTTP 201=1
Distribusi error_code  : SLOT_ALREADY_BOOKED=9
------------------------------------------------------------
VERIFIKASI DATABASE
Baris appointment untuk schedule_id=31 : 1
Baris appointment aktif (non-CANCELLED): 1
Status slot jadwal                     : BOOKED
============================================================
[PASS] Tepat 1 request berhasil (HTTP 201)
[PASS] Sisanya ditolak (HTTP 409)
[PASS] Tidak ada kegagalan jaringan
[PASS] Hanya 1 baris appointment tersimpan
[PASS] Hanya 1 appointment aktif
[PASS] Slot jadwal berubah menjadi BOOKED
[PASS] Pasien pemenang cocok dengan baris database
============================================================
HASIL: LOLOS — anti double-booking bekerja secara deterministik.
```

Exit code `0` = semua kriteria lolos, `1` = ada yang gagal.

## Cara kerja pengamanannya

1. **`DB::transaction()` + `lockForUpdate()`** — `AppointmentService::performCreateAppointment()`
   mengunci baris `doctor_schedules` secara eksklusif. Request lain menunggu,
   lalu membaca status terbaru (`BOOKED`) dan ditolak `409`.
2. **Unique index `unique_active_appointment`** — kolom virtual
   `active_schedule_id` bernilai `schedule_id` selama reservasi tidak `CANCELLED`.
   Ini benteng terakhir di level database bila ada jalur kode yang lupa memakai lock.
3. **UI** — frontend menutup modal konfirmasi, menampilkan banner 409, dan
   memuat ulang daftar slot.

## Troubleshooting

| Gejala | Solusi |
| --- | --- |
| `Hanya x/y worker yang siap` | Port terpakai atau backend error. Cek log di `%TEMP%\smart-clinic-race-*`, ganti `-FirstPort`. |
| `Gagal menyiapkan pasien uji` | Akun `concurrency.patient*` lama memakai password berbeda. Hapus akun tersebut lalu ulangi. |
| `Slot uji sudah memiliki N appointment` | Jalankan dengan `--cleanup`, atau pilih `--date` lain. |
| `--concurrency` ditolak | Nilai harus 5–50. |
| Worker tertinggal hidup | `-KeepWorkers` tidak dipakai? Hentikan dengan `taskkill /PID <pid> /T /F`. |

Akun uji `concurrency.patient01..NN@smartclinic.test` sengaja disimpan agar run
berikutnya lebih cepat. Untuk membersihkannya (setelah `--cleanup`):

```sql
DELETE FROM users WHERE email LIKE 'concurrency.patient%@smartclinic.test';
```

Foreign key `patients.user_id` memakai `cascadeOnDelete`, jadi data pasien ikut terhapus.
