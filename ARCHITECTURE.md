# ARCHITECTURE.md — Smart Clinic System

## 1. Arsitektur 3-Tier (Laravel + Vanilla JS)
Sistem dirancang memisahkan antara antarmuka klien statis dan server API stateless dalam 3 lapisan utama:

```text
+-------------------------------------------------------------------+
|                        TIER 1: CLIENT APP                         |
|           (HTML5 + Tailwind CSS + Vanilla JavaScript)             |
|  - Halaman Multi-Page (login, register, patient, receptionist,    |
|    doctor)                                                        |
|  - DOM Manipulation & Validasi Form Frontend (Anti Double-Click)  |
|  - Fetch API Wrapper (js/api.js) & Manajemen Token (localStorage) |
+---------------------------------+---------------------------------+
                                  | HTTP / JSON (REST API + Bearer Token)
                                  v
+-------------------------------------------------------------------+
|                   TIER 2: BUSINESS LOGIC LAYER                    |
|                (Laravel REST API - MVC + Service)                 |
|  - routes/api.php & Middlewares (auth:sanctum, RoleMiddleware)    |
|  - FormRequests (Validasi Input & Respon JSON 422)                |
|  - Controllers (Orkestrasi Request & HTTP JSON Response)          |
|  - Services (AppointmentService: DB::transaction & lockForUpdate) |
|  - Eloquent Models (Relasi & Query Builder)                       |
+---------------------------------+---------------------------------+
                                  | PDO / SQL (ACID Transactions)
                                  v
+-------------------------------------------------------------------+
|                   TIER 3: RELATIONAL DATABASE                     |
|                 (MySQL 8.0 InnoDB / PostgreSQL)                   |
|  - Penyimpanan Relasional Ternormalisasi                          |
|  - Row-Level Locking (SELECT ... FOR UPDATE)                      |
|  - Foreign Keys & Unique Constraints                              |
+-------------------------------------------------------------------+
```

### Detail Tech Stack
- **Client App (Tier 1):** HTML5 semantik, Tailwind CSS (via CDN untuk pengembangan cepat atau Tailwind CLI), dan JavaScript ES6+ Murni (`fetch`, `async/await`, ES Modules) tanpa framework frontend.
- **REST API (Tier 2):** PHP 8.2+, **Laravel 11/12** (API mode), **Laravel Sanctum** untuk autentikasi berbasis token.
- **Database (Tier 3):** **MySQL 8.0+ (Engine InnoDB wajib)** atau **PostgreSQL** (mendukung *row-level locking* dan transaksi ACID).

---

## 2. Skema Database & ERD (Entity Relationship Diagram)

```mermaid
erDiagram
    USERS ||--o| PATIENTS : "has profile"
    USERS ||--o| DOCTORS : "has profile"
    DOCTORS ||--o{ DOCTOR_SCHEDULES : "opens slots"
    PATIENTS ||--o{ APPOINTMENTS : "books"
    DOCTOR_SCHEDULES ||--o{ APPOINTMENTS : "reserved in"
    APPOINTMENTS ||--o| MEDICAL_RECORDS : "generates"

    USERS {
        bigint id PK
        string name
        string email UK
        string password
        enum role "PATIENT, RECEPTIONIST, DOCTOR"
        timestamps created_at_updated_at
    }

    PATIENTS {
        bigint id PK
        bigint user_id FK
        string nik UK
        date date_of_birth
        string phone
        enum insurance_type "UMUM, BPJS, ASURANSI_SWASTA"
        string insurance_number
        enum insurance_status "PENDING, VERIFIED, REJECTED"
        timestamps created_at_updated_at
    }

    DOCTORS {
        bigint id PK
        bigint user_id FK
        string specialization
        string license_number UK
        timestamps created_at_updated_at
    }

    DOCTOR_SCHEDULES {
        bigint id PK
        bigint doctor_id FK
        date schedule_date
        time start_time
        time end_time
        enum status "AVAILABLE, BOOKED, CLOSED"
        timestamps created_at_updated_at
    }

    APPOINTMENTS {
        bigint id PK
        string booking_code UK
        bigint patient_id FK
        bigint schedule_id FK
        enum status "CONFIRMED, CHECKED_IN, COMPLETED, CANCELLED"
        text notes
        timestamps created_at_updated_at
    }

    MEDICAL_RECORDS {
        bigint id PK
        bigint appointment_id FK "UNIQUE"
        text symptoms
        string vital_signs
        text diagnosis
        text prescription
        timestamps created_at_updated_at
    }
```

### Detail Pertahanan Integritas di Migrasi Laravel
1. **Composite Unique Key pada `doctor_schedules`:**
   ```php
   $table->unique(['doctor_id', 'schedule_date', 'start_time'], 'unique_doctor_slot');
   ```
2. **Benteng Pertahanan Anti Double-Booking pada Tabel `appointments`:**
   - **Jika menggunakan MySQL 8.0+:** Gunakan kolom *generated virtual* di migrasi agar satu `schedule_id` tidak bisa memiliki lebih dari satu reservasi aktif (`status != 'CANCELLED'`), namun tetap mengizinkan booking ulang jika reservasi sebelumnya dibatalkan:
     ```php
     $table->unsignedBigInteger('active_schedule_id')
           ->virtualAs("IF(status <> 'CANCELLED', schedule_id, NULL)")
           ->unique('unique_active_appointment');
     ```
   - **Jika menggunakan PostgreSQL:** Gunakan *Partial Unique Index* melalui `DB::statement`:
     ```sql
     CREATE UNIQUE INDEX unique_active_appointment 
     ON appointments (schedule_id) 
     WHERE status <> 'CANCELLED';
     ```

---

## 3. Aliran Data & Solusi *The 30% Hard Problem* (Laravel Locking)

Untuk mengatasi dua pasien yang mem-booking slot `10:00` pada milidetik yang sama, `AppointmentService` di Laravel menerapkan **Pessimistic Row-Level Locking** di dalam `DB::transaction()`:

```mermaid
sequenceDiagram
    autonumber
    actor P1 as Pasien A (Vanilla JS t=0ms)
    actor P2 as Pasien B (Vanilla JS t=0ms)
    participant API as Laravel (AppointmentService)
    participant DB as MySQL InnoDB / PostgreSQL

    P1->>API: POST /api/appointments {schedule_id: 101}
    P2->>API: POST /api/appointments {schedule_id: 101}

    API->>DB: [Tx1] DB::beginTransaction()
    API->>DB: [Tx2] DB::beginTransaction()

    API->>DB: [Tx1] DoctorSchedule::where('id', 101)->lockForUpdate()->first()
    Note over DB: Row 101 DIKUNCI (X-Lock) oleh Tx1!
    API->>DB: [Tx2] DoctorSchedule::where('id', 101)->lockForUpdate()->first()
    Note over DB: Tx2 MENUNGGU (Blocked) hingga Tx1 selesai

    DB-->>API: [Tx1] Return Row 101 (status = 'AVAILABLE')
    API->>DB: [Tx1] $schedule->update(['status' => 'BOOKED'])
    API->>DB: [Tx1] Appointment::create([...])
    API->>DB: [Tx1] DB::commit()
    Note over DB: Kunci Row 101 DILEPAS!
    API-->>P1: HTTP 201 Created (JSON Booking Berhasil)

    DB-->>API: [Tx2] Return Row 101 (status sekarang = 'BOOKED')
    Note over API: Validasi gagal: $schedule->status !== 'AVAILABLE'
    API->>DB: [Tx2] DB::rollBack()
    API-->>P2: HTTP 409 Conflict (JSON "Slot jadwal sudah dipesan pasien lain")
```

---

## 4. Struktur Direktori Proyek

```text
smart-clinic-system/
├── REQUIREMENTS.md
├── ARCHITECTURE.md
├── RULES.md
├── TASKS.md
├── backend/                              # Tier 2: Laravel REST API
│   ├── app/
│   │   ├── Exceptions/
│   │   │   └── SlotConflictException.php # Custom exception -> HTTP 409
│   │   ├── Http/
│   │   │   ├── Controllers/Api/
│   │   │   │   ├── AuthController.php
│   │   │   │   ├── DoctorController.php
│   │   │   │   ├── ScheduleController.php
│   │   │   │   ├── AppointmentController.php
│   │   │   │   ├── PatientController.php
│   │   │   │   └── MedicalRecordController.php
│   │   │   ├── Middleware/
│   │   │   │   └── RoleMiddleware.php    # Validasi role PATIENT/RECEPTIONIST/DOCTOR
│   │   │   └── Requests/                 # FormRequest validation classes
│   │   ├── Models/                       # User, Patient, Doctor, DoctorSchedule, Appointment, MedicalRecord
│   │   └── Services/
│   │       └── AppointmentService.php    # [CRITICAL] Transaksi ACID & lockForUpdate()
│   ├── bootstrap/app.php                 # Registrasi middleware & global JSON exception handler
│   ├── config/cors.php                   # Izin akses origin dari frontend HTML/JS
│   ├── database/
│   │   ├── migrations/                   # Skema tabel & unique constraints
│   │   └── seeders/                      # Data awal dokter, resepsionis, pasien, jadwal
│   ├── routes/
│   │   └── api.php                       # Definisi seluruh endpoint REST API
│   └── tests/
│       └── concurrency_test.js           # Skrip pengujian serangan double-booking (20-50 paralel)
└── frontend/                             # Tier 1: HTML + Tailwind CSS + Vanilla JS
    ├── index.html                        # Landing page & redirect sesuai role
    ├── login.html                        # Halaman Login
    ├── register.html                     # Halaman Registrasi Pasien
    ├── patient.html                      # Dashboard Pasien (Pilih Jadwal & Riwayat)
    ├── receptionist.html                 # Dashboard Resepsionis (Check-in, Jadwal, Asuransi)
    ├── doctor.html                       # Dashboard Dokter (Antrean & Input Diagnosis)
    └── js/
        ├── config.js                     # Base URL API Laravel (http://127.0.0.1:8000/api)
        ├── api.js                        # Wrapper fetch() otomatis menyisipkan Bearer Token & handle error
        ├── auth.js                       # Logika login, register, logout, dan proteksi halaman (guard)
        ├── patient.js                    # Manipulasi DOM & logika booking pada patient.html
        ├── receptionist.js               # Manipulasi DOM & logika operasional pada receptionist.html
        └── doctor.js                     # Manipulasi DOM & logika rekam medis pada doctor.html
```

---

## 5. Spesifikasi Endpoint REST API (`routes/api.php`)

| Method | Endpoint | Middleware / Role | Deskripsi |
| :--- | :--- | :--- | :--- |
| `POST` | `/api/auth/register` | Publik | Registrasi akun pasien baru (`users` + `patients`) |
| `POST` | `/api/auth/login` | Publik | Login & menghasilkan token Laravel Sanctum |
| `POST` | `/api/auth/logout` | `auth:sanctum` | Menghapus token aktif pengguna |
| `GET` | `/api/me` | `auth:sanctum` | Mendapatkan profil & role user yang sedang login |
| `GET` | `/api/doctors` | `auth:sanctum` | Mendapatkan daftar dokter & spesialisasi |
| `GET` | `/api/schedules` | `auth:sanctum` | Melihat slot jadwal dokter (filter `?doctor_id=&date=`) |
| `POST` | `/api/schedules` | `auth:sanctum`, `role:RECEPTIONIST` | Membuat slot jadwal baru untuk dokter |
| `POST` | `/api/appointments` | `auth:sanctum`, `role:PATIENT,RECEPTIONIST` | **[CRITICAL ACID]** Melakukan reservasi slot jadwal |
| `GET` | `/api/appointments` | `auth:sanctum` | Melihat daftar reservasi (otomatis difilter sesuai role) |
| `PATCH` | `/api/appointments/{id}/status` | `auth:sanctum`, `role:PATIENT,RECEPTIONIST` | Update status (`CANCELLED`, `CHECKED_IN`, `COMPLETED`) |
| `PATCH` | `/api/patients/{id}/insurance` | `auth:sanctum`, `role:RECEPTIONIST` | Verifikasi data asuransi/BPJS pasien |
| `PATCH` | `/api/medical-records/{id}` | `auth:sanctum`, `role:DOCTOR,RECEPTIONIST` | Memperbarui rekam medis (resepsionis: keluhan & tanda vital) |
| `POST` | `/api/medical-records` | `auth:sanctum`, `role:DOCTOR,RECEPTIONIST` | Menambahkan rekam medis (resepsionis: keluhan & tanda vital, dokter: + diagnosis & resep) |
| `GET` | `/api/medical-records/{appointmentId}` | `auth:sanctum`, `role:PATIENT,DOCTOR,RECEPTIONIST` | Melihat detail rekam medis |