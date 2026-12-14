# TASKS.md — Papan Eksekusi Proyek (Laravel + Vanilla JS)

Gunakan daftar tugas bertahap ini untuk memandu pengembangan aplikasi. Kerjakan secara berurutan per fase dan lakukan validasi pada setiap titik pemeriksaan (*checkpoint*).

---

## Fase 1: Setup Laravel & Skema Database (The 30% Foundation)
- [ ] **T-1.1:** Inisialisasi proyek Laravel di folder `backend/` (`composer create-project laravel/laravel backend`), aktifkan routing API (`php artisan install:api` dengan Laravel Sanctum), dan buat folder `frontend/` untuk file HTML/Tailwind/JS.
- [ ] **T-1.2:** Konfigurasi koneksi database MySQL 8.0 (InnoDB) atau PostgreSQL di `backend/.env` serta atur `backend/config/cors.php` agar mengizinkan request dari origin frontend lokal (misal: Live Server `http://127.0.0.1:5500`).
- [ ] **T-1.3:** Buat file migrasi Laravel untuk tabel `users` (tambahkan kolom `role`), `patients`, `doctors`, `doctor_schedules`, `appointments`, dan `medical_records`.
- [ ] **T-1.4:** Tambahkan *Foreign Keys*, composite `unique(['doctor_id', 'schedule_date', 'start_time'])` pada `doctor_schedules`, serta *Unique Constraint* reservasi aktif pada `appointments` (via *virtual generated column* di MySQL atau *partial index* di PostgreSQL).
- [ ] **T-1.5:** Buat `DatabaseSeeder.php` berisi data awal: 1 Resepsionis, 2 Dokter, 5 Pasien uji coba, dan 10 slot jadwal dokter untuk hari ini & besok, lalu jalankan `php artisan migrate:fresh --seed`.

---

## Fase 2: Backend Laravel — Autentikasi, RBAC & Data Master
- [ ] **T-2.1:** Buat `AuthController` untuk endpoint `POST /api/auth/register` (membungkus pembuatan `User` dan `Patient` dalam `DB::transaction`), `POST /api/auth/login` (mengembalikan token Sanctum + data role), `POST /api/auth/logout`, dan `GET /api/me`.
- [ ] **T-2.2:** Buat `RoleMiddleware.php` (`role:PATIENT`, `role:RECEPTIONIST`, `role:DOCTOR`) dan daftarkan aliasnya di `bootstrap/app.php`.
- [ ] **T-2.3:** Konfigurasi rendering exception global di `bootstrap/app.php` agar semua route `/api/*` selalu mengembalikan JSON terstandar (`success`, `message`, `error_code`).
- [ ] **T-2.4:** Buat `DoctorController` dan `ScheduleController` (`GET /api/doctors`, `GET /api/schedules` dengan filter dokter & tanggal, serta `POST /api/schedules` khusus Resepsionis).
- [ ] **T-2.5:** Buat `PatientController` (`PATCH /api/patients/{id}/insurance`) untuk fitur verifikasi status asuransi/BPJS oleh Resepsionis.

---

## Fase 3: Core Booking Engine & Concurrency Control (The 30% Hard Problem)
- [ ] **T-3.1:** Buat `SlotConflictException.php` yang otomatis merender HTTP `409 Conflict` dalam format JSON standar.
- [ ] **T-3.2:** Bangun `app/Services/AppointmentService.php` dengan method `createAppointment()` menggunakan `DB::transaction()` dan `DoctorSchedule::where('id', $id)->lockForUpdate()->firstOrFail()`.
- [ ] **T-3.3:** Tambahkan validasi di dalam transaksi: jika `$schedule->status !== 'AVAILABLE'`, lempar `SlotConflictException` (otomatis memicu *rollback* transaksi dan mengembalikan HTTP `409`).
- [ ] **T-3.4:** Buat `AppointmentController` (`POST /api/appointments`, `GET /api/appointments`, dan `PATCH /api/appointments/{id}/status` untuk fitur *Check-In* oleh Resepsionis dan pembatalan `CANCELLED` oleh Pasien yang mengembalikan status jadwal menjadi `AVAILABLE` secara atomik).
- [ ] **T-3.5:** Buat `MedicalRecordController` (`POST /api/medical-records` khusus Dokter saat status reservasi `CHECKED_IN` atau `COMPLETED`, serta `GET /api/medical-records/{appointmentId}`).

---

## Fase 4: Frontend Client App (HTML, Tailwind CSS & Vanilla JS)
- [ ] **T-4.1:** Buat struktur folder `frontend/` beserta `js/config.js` dan `js/api.js` (pembungkus `fetch()` dengan injeksi header `Authorization: Bearer <token>`, `Accept: application/json`, dan penanganan otomatis HTTP `401`).
- [ ] **T-4.2:** Buat halaman `login.html` dan `register.html` menggunakan Tailwind CSS serta hubungkan dengan `js/auth.js` untuk menyimpan token ke `localStorage` dan mengarahkan user ke dashboard sesuai `role`.
- [ ] **T-4.3:** Buat **Dashboard Pasien** (`patient.html` & `js/patient.js`):
  - Dropdown pilih dokter & input tanggal kunjungan.
  - Render grid kartu slot jam praktik secara dinamis (bedakan warna kartu `AVAILABLE` vs `BOOKED`).
  - Modal konfirmasi booking dengan tombol anti *double-click* (`btn.disabled = true`) dan penanganan error `409 Conflict` (tampilkan alert error + muat ulang slot otomatis).
  - Tabel/kartu "Reservasi Saya" untuk melihat kode booking, tombol batalkan jadwal, dan detail rekam medis/diagnosis.
- [ ] **T-4.4:** Buat **Dashboard Resepsionis** (`receptionist.html` & `js/receptionist.js`):
  - Tabel antrean pasien hari ini dengan tombol aksi **Check-In**.
  - Form tambah jadwal praktik dokter baru dan form verifikasi status asuransi/BPJS pasien.
- [ ] **T-4.5:** Buat **Dashboard Dokter** (`doctor.html` & `js/doctor.js`):
  - Daftar pasien yang sudah `CHECKED_IN` hari ini dan modal/form pengisian diagnosis serta rekam medis dasar.

---

## Fase 5: Pengujian Beban Ekstrem & Persiapan Presentasi (Wajib)
- [ ] **T-5.1:** Buat skrip pengujian konkurensi (`backend/tests/concurrency_test.js`) menggunakan `Promise.all()` pada Node.js untuk menembakkan 20–50 request `POST /api/appointments` secara serentak pada milidetik yang sama dengan `schedule_id` yang sama.
- [ ] **T-5.2:** Jalankan pengujian terhadap server Laravel dan verifikasi hasilnya: pastikan tepat **1 request mendapat HTTP 201**, **19–49 request mendapat HTTP 409**, dan jumlah baris aktif di tabel `appointments` untuk jadwal tersebut tetap **1**.
- [ ] **T-5.3:** Tulis panduan instalasi (`composer install`, `php artisan migrate --seed`, cara menjalankan frontend, dan cara menjalankan skrip `concurrency_test.js`) di `README.md` untuk demonstrasi *Edge Case* saat presentasi final.