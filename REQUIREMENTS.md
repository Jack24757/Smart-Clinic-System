# REQUIREMENTS.md — Smart Clinic System (Sistem Reservasi Klinik Pratama)

## 1. Gambaran Umum Proyek
**Smart Clinic System** adalah aplikasi manajemen reservasi dan operasional klinik pratama berbasis arsitektur **3-Tier**:
- **Tier 1 (Client App):** HTML5, Tailwind CSS, dan JavaScript Murni (Vanilla JS dengan Fetch API).
- **Tier 2 (Business Logic / REST API):** Laravel (PHP) dengan pola arsitektur MVC + Service Layer.
- **Tier 3 (Relational Database):** MySQL 8.0+ (InnoDB) atau PostgreSQL.

Proyek ini dibangun dengan **Paradigma 70/30**, di mana 70% fondasi antarmuka dan CRUD standar dipercepat menggunakan AI, sementara 30% rekayasa inti berfokus pada integritas data, transaksi ACID, keamanan otorisasi, dan pencegahan *race condition* pada pemesanan jadwal dokter.

### Tujuan Utama
1. Mempermudah pasien melakukan pendaftaran dan reservasi jadwal konsultasi dokter secara mandiri melalui antarmuka web yang ringan dan responsif.
2. Membantu resepsionis mengelola pendaftaran tatap muka (*walk-in*), verifikasi asuransi/BPJS, serta memantau antrean klinik.
3. Menyediakan pencatatan rekam medis dasar dan diagnosis oleh dokter/tenaga medis.
4. **Menjamin 0% Double-Booking** melalui kontrol konkurensi ketat di level Laravel Service & Database.

---

## 2. Aktor & Hak Akses (User Roles)
1. **Pasien (`PATIENT`)**
   - Mendaftar akun dan melengkapi profil medis/asuransi.
   - Melihat daftar dokter, spesialisasi, dan slot jadwal yang tersedia secara *real-time*.
   - Melakukan reservasi (*booking*) dan pembatalan jadwal konsultasi milik sendiri.
   - Melihat riwayat reservasi dan ringkasan rekam medis dasar miliknya.
2. **Resepsionis (`RECEPTIONIST`)**
   - Mendaftarkan pasien baru (*walk-in*) dan memverifikasi status asuransi/BPJS pasien.
   - Mengelola jadwal praktik dokter (membuat, mengubah, atau menutup slot jadwal).
   - Membantu membuatkan reservasi untuk pasien yang datang langsung atau via telepon.
   - Melakukan proses *check-in* saat pasien tiba di klinik dan memperbarui status kunjungan.
3. **Dokter (`DOCTOR`)**
   - Melihat daftar pasien yang terjadwal dan sudah *check-in* pada hari tersebut.
   - Mengisi dan memperbarui rekam medis dasar serta diagnosis pasca-konsultasi.

---

## 3. Spesifikasi Fungsional (Functional Requirements)

### FR-01: Autentikasi & Manajemen Profil Pasien
- **FR-01.1:** Pengguna dapat melakukan registrasi (default sebagai `PATIENT`) dengan email, kata sandi terenkripsi (`Hash::make`), NIK, nama lengkap, tanggal lahir, dan nomor telepon.
- **FR-01.2:** Pengguna dapat masuk (*login*) menggunakan email dan kata sandi untuk mendapatkan API Bearer Token (via **Laravel Sanctum**).
- **FR-01.3:** Pasien dapat menyimpan informasi penjamin pembayaran (`UMUM`, `BPJS`, atau `ASURANSI_SWASTA`) beserta nomor polis/kartu.
- **FR-01.4:** Resepsionis dapat memverifikasi dan mengubah status validitas asuransi pasien (`PENDING`, `VERIFIED`, `REJECTED`).

### FR-02: Manajemen Jadwal & Slot Dokter
- **FR-02.1:** Resepsionis dapat membuat jadwal praktik dokter berdasarkan tanggal, jam mulai, dan jam selesai (misal: sesi per 30 menit, pukul `10:00 - 10:30`).
- **FR-02.2:** Setiap slot jadwal memiliki status eksplisit: `AVAILABLE`, `BOOKED`, atau `CLOSED`.
- **FR-02.3:** Sistem hanya menampilkan slot berstatus `AVAILABLE` dan belum melewati waktu saat ini pada halaman pemesanan pasien.

### FR-03: Reservasi Jadwal (Core Booking Engine)
- **FR-03.1:** Pasien maupun Resepsionis dapat memesan slot jadwal dokter yang berstatus `AVAILABLE`.
- **FR-03.2:** Pemesanan menghasilkan nomor kode booking unik (contoh: `CLN-20261123-001`) dan mengubah status slot menjadi `BOOKED` secara atomik.
- **FR-03.3:** Pembatalan reservasi oleh pasien maksimal dilakukan 2 jam sebelum jadwal; jika berhasil dibatalkan, status slot jadwal otomatis kembali menjadi `AVAILABLE`.

### FR-04: Alur Kunjungan & Rekam Medis Dasar
- **FR-04.1:** Siklus status reservasi mengikuti *state machine*: `CONFIRMED` -> `CHECKED_IN` -> `COMPLETED` (atau `CANCELLED`).
- **FR-04.2:** Saat status reservasi `CHECKED_IN` atau `COMPLETED`, Dokter dapat menginput keluhan utama, catatan pemeriksaan fisik dasar (tekanan darah, suhu), diagnosis, dan resep/tindakan.
- **FR-04.3:** Satu reservasi maksimal hanya memiliki satu entri rekam medis.

---

## 4. Spesifikasi Non-Fungsional & *The 30% Hard Problem*

### NFR-01: Integritas Jadwal & Anti Double-Booking (Prioritas Utama)
- **Skenario Ekstrem:** Dua atau lebih pasien menekan tombol **"Konfirmasi Booking"** di halaman HTML untuk dokter yang sama, tanggal yang sama, dan jam yang sama persis (misal: `10:00 Pagi`) pada milidetik yang sama.
- **Kriteria Penerimaan (Acceptance Criteria):**
  1. Laravel **wajib** menggunakan transaksi database **ACID** (`DB::transaction`) disertai mekanisme *Pessimistic Locking* (`->lockForUpdate()`) serta *Unique Constraint* pada level database.
  2. Hanya **1 (satu) request** pertama yang berhasil di-*commit* ke database dengan status HTTP `201 Created`.
  3. Request kedua dan seterusnya **wajib ditolak secara absolut** tanpa menyebabkan *deadlock* atau *server crash*, serta mengembalikan respons JSON dengan status HTTP `409 Conflict` dan pesan yang jelas (contoh: *"Maaf, slot jadwal ini baru saja dipesan oleh pasien lain. Silakan pilih waktu lain."*).

### NFR-02: Keamanan, CORS & Otorisasi
- Semua endpoint terproteksi wajib menggunakan middleware `auth:sanctum` dan middleware kustom pengecekan peran (`role:PATIENT`, `role:RECEPTIONIST`, `role:DOCTOR`).
- Backend Laravel wajib mengonfigurasi `config/cors.php` agar halaman HTML/JS murni dapat berkomunikasi dengan REST API secara aman tanpa terblokir kebijakan CORS browser.

### NFR-03: Validasi Berlapis
- Validasi awal dilakukan di sisi JavaScript murni (mencegah input kosong & *double-click* tombol), lalu divalidasi ulang secara ketat di sisi Laravel menggunakan `FormRequest`.

---

## 5. Skenario Pengujian (Test Scenarios untuk Presentasi)
1. **Happy Path:** Pasien mendaftar lewat `register.html` -> Login -> Memilih dokter & slot `10:00` di `patient.html` -> Booking berhasil -> Resepsionis verifikasi asuransi & *check-in* di `receptionist.html` -> Dokter mengisi diagnosis di `doctor.html` -> Status selesai.
2. **Edge Case 1 (Concurrency Attack / Double-Booking):** Menjalankan skrip pengujian konkurensi (misal: skrip Node.js/PHP/k6 yang menembakkan 20 request `POST /api/appointments` secara bersamaan dengan `schedule_id` yang sama). Hasil harus menunjukkan tepat **1 sukses (`201`)** dan **19 gagal (`409`)**, serta hanya ada **1 baris data reservasi aktif** di database.
3. **Edge Case 2 (Invalid State Transition):** Mencoba mengisi diagnosis pada reservasi yang berstatus `CANCELLED` -> Laravel menolak dengan HTTP `422 Unprocessable Entity`.