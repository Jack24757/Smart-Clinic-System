# RULES.md — Standar Rekayasa & Konvensi Kode (Laravel + Vanilla JS)

Dokumen ini menjadi pedoman wajib bagi pengembang dan asisten AI saat menulis, memodifikasi, atau melakukan *review* kode pada proyek **Smart Clinic System**.

---

## 1. Aturan Utama Paradigma 70/30
1. **Jangan Mengorbankan Integritas demi Kecepatan:** AI boleh membantu menyusun halaman HTML/Tailwind CSS dan CRUD standar (70%), tetapi kode yang menyentuh **transaksi pemesanan jadwal, `lockForUpdate()`, dan otorisasi peran** (30%) tidak boleh disederhanakan menjadi `DoctorSchedule::find()` lalu `Appointment::create()` tanpa blok transaksi.
2. **Anti "Demo-Quality Trap":** Dilarang mengecek ketersediaan jadwal di luar transaksi database. Pola *Check-Then-Act* tanpa *row-level lock* adalah bug fatal karena rentan terhadap *race condition*.

---

## 2. Aturan Backend Laravel & Transaksi ACID (Wajib)
1. **Paksa Respon JSON di API:** Seluruh route di `routes/api.php` wajib mengembalikan JSON meskipun klien lupa mengirim header `Accept: application/json` (konfigurasikan `$request->shouldRenderJsonWhen(...)` di `bootstrap/app.php`).
2. **Transaksi Eksplisit & Row-Level Locking:**
   Setiap proses reservasi pada `AppointmentService::createAppointment()` **wajib** mengikuti pola berikut:
   ```php
   return DB::transaction(function () use ($data) {
       // 1. Kunci baris jadwal secara eksklusif (Pessimistic Locking)
       $schedule = DoctorSchedule::where('id', $data['schedule_id'])
           ->lockForUpdate()
           ->firstOrFail();

       // 2. Validasi status setelah baris terkunci
       if ($schedule->status !== 'AVAILABLE') {
           throw new SlotConflictException('Maaf, slot jadwal ini baru saja dipesan oleh pasien lain.');
       }

       // 3. Perbarui status slot & buat reservasi secara atomik
       $schedule->update(['status' => 'BOOKED']);

       return Appointment::create([
           'booking_code' => $this->generateBookingCode(),
           'patient_id'   => $data['patient_id'],
           'schedule_id'  => $schedule->id,
           'status'       => 'CONFIRMED',
           'notes'        => $data['notes'] ?? null,
       ]);
   });
   ```
3. **Penanganan Konflik & Unique Violation:**
   - Custom `SlotConflictException` wajib dirender menjadi HTTP `409 Conflict`.
   - Jika database melempar `Illuminate\Database\QueryException` dengan kode duplikasi (`1062` di MySQL atau `23505` di PostgreSQL), tangkap pengecualian tersebut dan ubah menjadi HTTP `409 Conflict`, bukan `500 Internal Server Error`.
4. **Thin Controller, Fat Service:**
   - Controller di `app/Http/Controllers/Api/` hanya memanggil `FormRequest` untuk validasi, meneruskan data ke `Service`, dan mengembalikan `response()->json(...)`.
   - Seluruh logika bisnis dan transaksi database ditempatkan di `app/Services/`.

---

## 3. Standar Format JSON & HTTP Status Code
Semua endpoint REST API Laravel wajib mengembalikan struktur JSON yang seragam:
- **Sukses (`200` / `201`):**
  ```json
  {
    "success": true,
    "message": "Reservasi jadwal berhasil dibuat.",
    "data": { ... }
  }
  ```
- **Gagal (`400` / `401` / `403` / `409` / `422`):**
  ```json
  {
    "success": false,
    "message": "Maaf, slot jadwal ini baru saja dipesan oleh pasien lain.",
    "error_code": "SLOT_ALREADY_BOOKED"
  }
  ```
- **Kode Status Wajib:**
  - `201 Created`: Registrasi dan booking baru berhasil disimpan.
  - `401 Unauthorized`: Token Sanctum tidak ada atau tidak valid.
  - `403 Forbidden`: User login, tetapi *role* tidak diizinkan mengakses endpoint.
  - `409 Conflict`: **Wajib** ketika terjadi bentrok jadwal (*double-booking*) atau duplikasi NIK/email.
  - `422 Unprocessable Entity`: Validasi `FormRequest` gagal atau transisi status kunjungan tidak valid.

---

## 4. Aturan Frontend (HTML, Tailwind CSS & Vanilla JS)
1. **Sentralisasi HTTP Request (`js/api.js`):**
   - Dilarang menulis `fetch()` berulang-ulang dengan konfigurasi header manual di setiap file halaman.
   - Wajib menggunakan fungsi pembungkus `apiRequest(endpoint, options)` yang otomatis menambahkan header:
     - `Content-Type: application/json`
     - `Accept: application/json`
     - `Authorization: Bearer <token_dari_localStorage>`
   - Jika menerima status `401 Unauthorized`, `apiRequest` wajib menghapus token dari `localStorage` dan mengarahkan pengguna ke `login.html`.
2. **Dilarang Optimistic UI pada Booking:**
   - Jangan mengubah warna/status kartu jadwal di DOM menjadi "Terpesan" sebelum `fetch()` menerima respons `201 Created` dari Laravel.
3. **Pencegahan Double-Click:**
   - Saat tombol **"Konfirmasi Booking"** diklik, JavaScript wajib langsung mengatur `submitBtn.disabled = true` dan mengubah teks tombol menjadi *"Memproses..."* hingga `try...finally` selesai.
4. **Penanganan HTTP `409 Conflict` yang Informatif:**
   - Jika server mengembalikan `409 Conflict`, Vanilla JS wajib menampilkan banner/alert peringatan berwarna merah dengan pesan dari server, menutup modal konfirmasi, dan otomatis memanggil ulang fungsi `loadSchedules()` untuk menyegarkan tampilan slot terbaru.
5. **Keamanan Manipulasi DOM (Anti-XSS):**
   - Gunakan `.textContent` saat menampilkan data inputan pengguna (nama pasien, keluhan, catatan diagnosis) ke elemen HTML. Hindari menyisipkan string mentah dari user langsung ke `.innerHTML`.

---

## 5. Konvensi Penamaan (Naming Conventions)
- **Database & Kolom (Laravel Migrations):** `snake_case` (contoh: `doctor_schedules`, `booking_code`, `insurance_status`).
- **PHP / Laravel:**
  - Class (Controller, Model, Service, Request, Middleware): `PascalCase` (contoh: `AppointmentService`, `StoreAppointmentRequest`).
  - Method & Variabel: `camelCase` (contoh: `createAppointment`, `$scheduleId`).
- **HTML & Vanilla JS:**
  - Nama file HTML & JS: `kebab-case` (contoh: `patient.html`, `receptionist.html`, `api.js`).
  - Variabel & Fungsi JS: `camelCase` (contoh: `fetchDoctorSchedules`, `selectedScheduleId`).
  - Konstanta JS: `UPPER_SNAKE_CASE` (contoh: `API_BASE_URL`).