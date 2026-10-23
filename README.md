# Fitnez Web

Aplikasi manajemen gym berbasis web dengan arsitektur *multi-role workspace*: **Public (Landing)**, **Admin**, **Member**, dan **Trainer** (termasuk dukungan *dual-role* Member + Trainer).

## Tech Stack

| Layer | Teknologi |
|---|---|
| **Frontend** | Vue 3.5, TypeScript 6, Pinia 3, Vue Router 5, Tailwind CSS 3, VeeValidate + Zod, Chart.js, Vite 8 |
| **Backend** | Laravel 13, PHP 8.4-FPM, Custom HS256 JWT (`JwtService`), PhpSpreadsheet, WebPush |
| **Real-time** | Node.js 22 + Socket.io 4.8 (Port `6001`, autentikasi internal `X-Internal-Secret`) |
| **Database & Infra** | PostgreSQL 16 Alpine, Nginx Stable Alpine (Port `8080`), Docker Compose |
| **Code Quality** | Husky v9, lint-staged, Oxlint, ESLint, Prettier, Laravel Pint, PHPUnit & Vitest |

## Struktur Folder Utama

Folder aplikasi utama dipisahkan menjadi `backend/` dan `frontend/` dengan arsitektur berbasis fitur (*Feature-Based / Modular Architecture*):

```txt
Fitnez-Website/
├── backend/
│   ├── app/
│   │   ├── Events/ & Listeners/    # Event real-time (Chat, Notification, Attendance)
│   │   ├── Features/               # Modul domain (Auth, Attendance, Booking, Chat, Dashboard, Excel, HireTrainer, Mealplan, Notifications, Payments, Profile, Reports, Schedule, Sse, Trainer, Workoutplan)
│   │   ├── Http/Middleware/        # JwtAuthenticate, EnsureRole, EnsureActiveMembership, TrackLandingVisit
│   │   ├── Models/                 # Eloquent ORM Models
│   │   ├── Shared/Requests/        # FormRequest validations
│   │   └── Support/                # ApiResponse, SocketioBroadcast, SseProgress
│   ├── docker/                     # Dockerfile PHP-FPM & konfigurasi Nginx
│   ├── realtime/                   # Server WebSocket Socket.io (Node.js)
│   └── tests/                      # Unit & Feature tests (PHPUnit)
├── frontend/
│   ├── entries/                    # Multi-Page App (MPA) HTML entries (admin.html, member.html, trainer.html)
│   └── src/
│       ├── features/               # Modul fitur (Attendance, Auth, Chat, Dashboard, ErrorPages, HireTrainer, Landing, Mealplan, MemberProgressMonitoring, Notifications, NutritionCalculator, NutritionMonitoring, Payments, PaymentsReview, Profile, Registration, RentHistory, Reports, Schedule, Workoutplan)
│       └── shared/                 # Komponen UI reusable, HTTP/Socket client, stores, composables, utils
├── .husky/                         # Pre-commit hook (lint-staged + Laravel Pint)
└── docker-compose.yml              # Orkestrasi container (app, nginx, frontend, socketio, db)
```

## Workspace Access

Setiap role memiliki *entrypoint* aplikasi tersendiri:

| Role | URL | Router Mode |
|---|---|---|
| **Public (Landing)** | `http://localhost:5173` | Web History (`index.html`) |
| **Admin** | `http://localhost:5173/entries/admin.html` | Hash History (`admin.html`) |
| **Member** | `http://localhost:5173/entries/member.html` | Hash History (`member.html`) |
| **Trainer** | `http://localhost:5173/entries/trainer.html` | Hash History (`trainer.html`) |

### Fitur Per Role

| Fitur | Admin | Member | Trainer |
|---|:---:|:---:|:---:|
| Dashboard & Statistik | ✅ | ✅ (Attendance) | ✅ |
| Manajemen User & Trainer | ✅ | — | — |
| Konfirmasi Pendaftaran Member & Aplikasi Trainer | ✅ | — | — |
| Konfirmasi Pembayaran (Membership & Booking) | ✅ | ✅ (Riwayat & Upload Bukti) | — |
| Laporan Check-in & Export Bulanan (`.xlsx`) | ✅ | — | — |
| Laporan Kehadiran & Pembayaran | ✅ | — | — |
| Landing Visit & Visitor Analytics | ✅ | — | — |
| Auth Activity Logs | ✅ | — | — |
| Bulk Import & Export Excel (dengan Progress SSE) | ✅ | — | — |
| Manajemen Paket Membership | ✅ | ✅ (Renewal) | — |
| Manajemen Jadwal & Kelas | ✅ | ✅ | ✅ |
| Workout Plan, Tracking & Export CSV | — | ✅ | — |
| Meal Plan & Nutrition Calculator | — | ✅ | ✅ (Monitoring) |
| Attendance (Check-in / Check-out) | — | ✅ | ✅ |
| Hire Trainer & Booking Sesi | — | ✅ | — |
| Chat Real-time & Lampiran File | — | ✅ | ✅ |
| Notifications & Web Push | ✅ | ✅ | ✅ |
| Profile, Settings & Switch Workspace | ✅ | ✅ | ✅ |
| Member Progress Monitoring | — | — | ✅ |
| Rent History / Komisi Trainer | — | — | ✅ |
| Pengajuan Menjadi Trainer (CV & Sertifikat PDF) | — | ✅ | — |

## Dummy Accounts

Semua akun dummy menggunakan password: `FitnezTeam2@2026`

| Email | Role | Keterangan |
|---|---|---|
| `admin@fitnez.test` | Admin | Akses penuh ke Admin Workspace |
| `trainer@fitnez.test` | Member + Trainer (*dual role*) | Dapat berpindah antara Member & Trainer Workspace |
| `member@fitnez.test` | Member | Akses Member Workspace dengan paket aktif |

---

## Panduan Instalasi & Menjalankan Project

Saran utama: jalankan project ini lewat **WSL Debian/Ubuntu** (atau Linux/macOS) supaya permission Laravel, storage upload, log, dan volume Docker lebih stabil.

### 1. Masuk ke Folder Project
Buka terminal dan masuk ke folder utama project yang berisi `docker-compose.yml`, `backend/`, dan `frontend/`:

```bash
cd ~/Fitnez/fitnez-web
```

### 2. Matikan Container Lama
Sebelum menjalankan ulang project, matikan container lama agar tidak bentrok:

```bash
docker compose down --remove-orphans
```

### 3. Siapkan File `.env`
Pastikan file konfigurasi environment tersedia di `backend/.env` (bisa disalin dari `backend/.env.example`):

```bash
cp backend/.env.example backend/.env
```

Pastikan variabel penting berikut terisi di `backend/.env`:
```env
APP_ENV=local
MAIL_MAILER=log
JWT_SECRET=ganti-dengan-secret-minimal-32-karakter
SOCKETIO_INTERNAL_SECRET=ganti-dengan-secret-internal-socketio
SOCKETIO_INTERNAL_URL=http://socketio:6001
```

### 4. Jalankan Docker
Jalankan seluruh container dari root project:

```bash
docker compose up -d --build
```

Cek status container:

```bash
docker compose ps
```

### 5. Install Dependency Laravel
Setelah container hidup, install dependency backend Laravel:

```bash
docker compose exec app composer install
```

### 6. Generate Laravel Key & Bersihkan Cache
Jalankan:

```bash
docker compose exec app php artisan key:generate
docker compose exec app php artisan optimize:clear
```

### 7. Jalankan Migration & Seeder Database
Jalankan migration dan masukkan data awal (akun dummy, paket membership, jadwal, dll.):

```bash
docker compose exec app php artisan migrate
docker compose exec app php artisan db:seed
```

*(Jika muncul konfirmasi di terminal, ketik `yes`)*

### 8. Cek Permission Laravel Storage dan Log
Project ini menyimpan log serta dokumen upload seperti CV/Sertifikat trainer dan bukti pembayaran di `storage/`. Cek permission dengan:

```bash
docker compose exec -u www-data app sh -lc "echo test >> storage/logs/laravel.log && mkdir -p storage/app/private/trainer-applications/test && rmdir storage/app/private/trainer-applications/test"
```

Jika muncul error `Permission denied`, jalankan:

```bash
docker compose exec app mkdir -p storage/logs bootstrap/cache
docker compose exec app chmod -R ug+rwX storage bootstrap/cache
docker compose exec app chown -R www-data:www-data storage bootstrap/cache
```

### 9. Akses File Upload & Dokumen
- Dokumen sensitif (seperti CV/Sertifikat pengajuan trainer dan ekspor laporan) dilindungi oleh endpoint API terautentikasi dan diunduh/ditampilkan di frontend menggunakan header `Authorization: Bearer` + `Blob` URL (tanpa mengekspos token di query string URL).
- File publik di `storage/app/public/` tetap dapat diakses lewat `/storage/...` yang sudah diarahkan oleh Nginx.

### 10. Cek Build & Linting Frontend
Untuk memastikan seluruh komponen Vue, route, dan tipe TypeScript valid:

```bash
docker compose exec frontend npm run build
docker compose exec frontend npm run lint
```

Modul Cookie Consent dan Kebijakan Privasi berada pada lokasi berikut:
1. `frontend/src/shared/components/privacy/CookieConsent.vue`
2. `frontend/src/shared/utils/cookieConsent.ts`
3. `frontend/src/features/Landing/pages/PrivacyCookiePolicy.vue`
4. `frontend/src/features/Landing/services/landingVisitService.ts` *(hanya berjalan setelah pengguna menyetujui cookie `analytics`)*

### 11. Buka Website Local
- **Frontend Vue**: `http://localhost:5173`
- **Backend API (Nginx)**: `http://localhost:8080/api`
- **Realtime Server (Socket.io)**: `http://localhost:6001` (otomatis mendukung `ws://` di HTTP dan `wss://` di HTTPS)

### 12. Cara Cek OTP di Local Development
Di environment `local`, kode OTP dapat dilihat melalui log Laravel:

```bash
docker compose exec app tail -n 80 storage/logs/laravel.log
```

> **Catatan Keamanan:** Di luar environment `local`, kode OTP **tidak** ditulis ke file log, disimpan dalam bentuk *hash* di database, serta dibatasi jumlah percobaan gagalnya (*attempt limit*) dan dilengkapi *rate limiting* (`throttle`).

---

## Command Ringkas Setup dari Awal

```bash
docker compose up -d --build
docker compose ps

docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan optimize:clear
docker compose exec app php artisan migrate
docker compose exec app php artisan db:seed

docker compose exec frontend npm run build
```

---

## Pengujian, Linting & Pre-Commit Hook (Husky)

Proyek ini menggunakan **Husky v9** (`.husky/pre-commit`) untuk menjaga kualitas dan kerapian kode secara otomatis setiap kali melakukan `git commit`:
1. **Frontend (`lint-staged`)**: Otomatis menjalankan `oxlint --fix`, `eslint --fix --cache`, dan `prettier --write` pada file yang di-*stage*.
2. **Backend (`Laravel Pint`)**: Otomatis menjalankan `php vendor/bin/pint --dirty` untuk merapikan format kode PHP sesuai standar PSR-12 dan memasukkannya kembali ke *staging area*.

Perintah manual untuk pengujian & pemformatan:

```bash
# Backend Test & Format
cd backend
php artisan test
php vendor/bin/pint --dirty

# Frontend Build, Lint & Format
cd frontend
npm run build
npm run lint
npm run format
```

---

## Penjelasan Alur Fitur Utama

### 1. Authentication, Attendance & Profile
- **Authentication & Registrasi**:
  1. Calon member mendaftar dengan mengisi data diri, memilih paket membership, dan mengunggah bukti pembayaran. Setelah diverifikasi dan disetujui Admin, akun member otomatis dibuat dan aktif.
  2. Calon member dapat mengecek status pendaftarannya secara langsung melalui halaman *Registration Status*.
  3. Fitur **Lupa Password** menggunakan alur OTP 2 langkah: verifikasi kode OTP terlebih dahulu (*peek validation*), diikuti pengisian password baru (*consume OTP*).
  4. Saat pengguna **Logout**, sistem mencabut (*revoke*) token JWT di server, memutus koneksi WebSocket, dan menghapus langganan Web Push.
- **Attendance**:
  - Member (dengan paket aktif) dan Trainer dapat melakukan **Check-in** saat mulai berolahraga/bertugas dan **Check-out** saat selesai. Aktivitas ini dipancarkan secara real-time ke dashboard.
- **Profile & Perpanjangan Membership**:
  - Pengguna dapat memperbarui profil dan password.
  - Member dapat mengajukan **Renewal Membership** dengan memilih paket baru dan mengunggah bukti transfer. Setelah dikonfirmasi Admin (`confirmRenewal`), paket akan langsung aktif (jika masa aktif lama sudah habis) atau masuk ke antrean perpanjangan otomatis (`renewal_package_id`).
  - Akun *dual-role* (Member + Trainer) dapat berpindah workspace melalui tombol **Switch Workspace** dengan sesi yang tersinkronisasi penuh.

### 2. Workout Plan & Notifications
- **Workout Plan**:
  1. Member dapat membuat, mengubah, dan menghapus rencana latihan harian (lengkap dengan set, repetisi, beban, durasi, kalori, dan video tutorial).
  2. Member dapat mencatat progres latihan (*workout tracking*) dan mengekspor jadwal latihan ke format **CSV** (dilengkapi sanitasi anti *CSV Formula Injection*).
- **Notifications & Web Push**:
  - Notifikasi real-time dikirimkan melalui Socket.io dan Web Push untuk setiap aktivitas penting di workspace **Member**, **Trainer**, dan **Admin**.
  - Admin dapat menyetujui atau menolak pendaftaran member dan pengajuan trainer langsung dari halaman notifikasi maupun halaman review khusus.

### 3. Trainer Monitoring, Komisi & Laporan Admin
- **Member Progress Monitoring (Trainer)**:
  - Trainer dapat memantau daftar member yang mem-booking dirinya, termasuk progres Workout Plan, log latihan yang diselesaikan, dan asupan kalori harian (Meal Plan).
- **Rent History / Komisi (Trainer)**:
  - Menampilkan ringkasan total transaksi, pendapatan bersih, komisi yang sudah dicairkan (*disbursed*), dan yang masih tertunda (*pending*), lengkap dengan filter status dan rentang tanggal.
- **Payments & Check-in Reports (Admin)**:
  - Admin dapat memverifikasi bukti pembayaran registrasi member, perpanjangan paket, dan booking trainer.
  - Halaman **Check-in Logs & Reports** menampilkan metrik kehadiran dan pendapatan, filter klasifikasi (`member_checkin` / `trainer_checkin`), serta fitur unduh laporan bulanan dalam format `.xlsx`.

### 4. Hire Trainer, Schedule & Real-Time Chat
- **Hire Trainer**:
  - Member mencari trainer berdasarkan spesialisasi, memilih tanggal mulai, jumlah sesi per minggu, hari, dan jam sesi (sistem otomatis mencegah *double-booking* pada jadwal trainer yang bentrok).
  - Alur status booking: `pending` → upload bukti bayar (`pending_payment`) → dikonfirmasi Admin (`confirmed`).
- **Schedule & Classes**:
  - Menampilkan jadwal sesi personal trainer dan kelas gym. Pendaftaran kelas (*Join Class*) menggunakan penguncian transaksi database (`lockForUpdate`) untuk mencegah kapasitas kelas melebihi kuota.
- **Real-Time Chat**:
  - Aktif antara member dan trainer yang memiliki relasi booking. Menggunakan WebSocket (Socket.io) dengan *fallback* polling, mendukung pengiriman lampiran file tervalidasi, dan otomatis membersihkan *channel listener* saat berpindah kontak.

### 5. Meal Plan & Kalkulator Gizi
1. Member menghitung kebutuhan kalori harian (**BMR**, **TDEE**, dan target makronutrisi) berdasarkan berat badan, tinggi badan, usia, jenis kelamin, tingkat aktivitas, dan tujuan (*Weight Loss / Maintenance / Gain*).
2. Hasil kalkulasi dapat disimpan sebagai **Daily Limit** harian.
3. Member mencatat makanan yang dikonsumsi beserta kalorinya (wajib menetapkan *Daily Limit* terlebih dahulu), dan sistem menghitung sisa kalori harian secara otomatis.
