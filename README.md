# Form Status Report BO — Revitalisasi & IFP

Aplikasi web pelaporan status progres **Branch Office (BO)** untuk program **Revitalisasi** dan **IFP**, dibangun dengan **Laravel 13**, **Vue 3**, **Vite**, dan **Supabase PostgreSQL**.

---

## Fitur Utama

- **Dual Program Switcher**: Beralih antara **Program Revitalisasi** dan **Program IFP** lengkap dengan badge jumlah sekolah masing-masing program.
- **Pilihan BO & Sekolah Target On-Demand**:
  - Kondisi awal dibuka kosong agar pengguna memilih Branch Office dan Sekolah Target secara eksplisit.
  - Mendukung **146 Branch Office** dengan dropdown searchable cepat.
  - Optimasi query tunggal PostgreSQL dengan covering index `(program, bo_id, nama_sekolah)`, payload JSON ringkas (`stages: {}` untuk sekolah yang belum memiliki laporan), cache lokal untuk daftar BO/total program, dan cache per-BO di frontend.
- **Pelaporan 6 Tahapan Progres & Sub-Tahapan**:
  1. **Penyerahan Proposal** (`proposal`)
  2. **Penyusunan & Approval RAB** (`rab`)
  3. **PO** (`po`)
  4. **Pengadaan / Pelaksanaan** (`pelaksanaan`)
  5. **Pengiriman ke Sekolah** (`pengiriman`)
  6. **Barang Diterima Relasi (BAST)** (`bast`)
  - Setiap tahap mendukung status (`Belum Mulai`, `Dalam Proses`, `Selesai`, `Kendala / Tertunda`), tanggal mulai & selesai (dengan validasi `tanggal_selesai >= tanggal_mulai`), catatan, sub-tahapan, serta modal ringkasan progres sekolah.
- **Streaming Importer XLSX & CSV**: Artisan command `app:import-schools-from-xlsx` menggunakan `ZipArchive` streaming + `XMLReader` / `fgetcsv` dan chunk upsert per `2.000` baris.
- **Supabase Keep-Alive**: Endpoint `GET /api/health/supabase`, Artisan command `php artisan supabase:keep-alive`, jadwal cron harian di `vercel.json`, serta backup workflow GitHub Actions (`.github/workflows/supabase-keep-alive.yml`) untuk mencegah auto-pause Supabase Free Tier.

---

## Tech Stack

- **Backend**: PHP `^8.3`, Laravel Framework `^13.17`
- **Frontend**: Vue `^3.5.47`, Vite `^8.0.0`, Bootstrap `^5.3.9`, Bootstrap Icons `^1.13.2`
- **Database**: Supabase PostgreSQL (`pgsql`)
- **Hosting Serverless**: Vercel (`vercel-php@0.7.4`)

---

## Struktur API

| Method | Endpoint | Deskripsi |
| :--- | :--- | :--- |
| `GET` | `/api/report-data` | Mengambil daftar BO, total sekolah per program, dan daftar sekolah jika `bo_id` diberikan (`?program=...&bo_id=...&refresh=1`). |
| `GET` | `/api/schools` | Mengambil daftar sekolah ringkas berdasarkan `program` dan `bo_id`. |
| `POST` | `/api/schools` | Menambahkan sekolah target baru dan menginisialisasi 6 tahapan awal. |
| `PUT` | `/api/schools/{school}/stages/{stageKey}` | Memperbarui status, tanggal, catatan, dan sub-tahap pada tahapan tertentu. |
| `GET` | `/api/health/supabase` | Keep-alive & health check langsung ke Supabase (`throttle:10,1`, mendukung `Authorization: Bearer`, `X-Keep-Alive-Token`, atau `?token=`). |

---

## Menjalankan di Lokal

### 1. Instalasi Dependensi
```bash
composer install
npm install
```

### 2. Konfigurasi Environment
Salin `.env.example` menjadi `.env`, buat `APP_KEY`, lalu isi koneksi Supabase PostgreSQL Anda:
```bash
cp .env.example .env
php artisan key:generate
```

Pastikan variabel database di `.env` mengarah ke Supabase:
```env
DB_CONNECTION=pgsql
DB_HOST=db-or-pooler-host.supabase.com
DB_PORT=5432
DB_DATABASE=postgres
DB_USERNAME=postgres
DB_PASSWORD=your-password
DB_SSLMODE=require

CACHE_STORE=file
```

### 3. Migrasi, Seeding, & Import Data
```bash
php artisan migrate
php artisan db:seed --class=BranchOfficeSeeder
```

Untuk mengimpor data sekolah dari file `.xlsx` atau `.csv`:
```bash
php artisan app:import-schools-from-xlsx "path/ke/Revit_Supabase.xlsx" --program=revitalisasi --fresh
php artisan app:import-schools-from-xlsx "path/ke/IFP_Supabase.xlsx" --program=ifp --fresh
```

### 4. Build & Jalankan Server
```bash
npm run build
php artisan serve
```
Atau jalankan server development Vite secara bersamaan dengan `npm run dev`.

---

## Pengujian & Code Formatting

```bash
# Menjalankan feature & command tests (menggunakan transaksi rollback ke pgsql)
php artisan test --compact

# Memeriksa/merapikan style PHP dengan Laravel Pint
php vendor/bin/pint --format agent

# Menguji koneksi keep-alive ke Supabase secara langsung
php artisan supabase:keep-alive
```

---

## Deploy ke Vercel & Keep-Alive Supabase

Project ini sudah dilengkapi konfigurasi serverless Vercel:
- [`api/index.php`](api/index.php): Entrypoint PHP serverless dengan normalisasi `SCRIPT_NAME` / `SCRIPT_FILENAME` agar prefix `/api/*` tetap terbaca oleh Laravel.
- [`bootstrap/app.php`](bootstrap/app.php): Konfigurasi `trustProxies(at: '*')` serta pengalihan direktori `storage` ke `/tmp/storage` saat berjalan di environment `VERCEL`.
- [`vercel.json`](vercel.json): Runtime `vercel-php@0.7.4`, build Vite (`npm install && npm run build`), routing aset statis + catch-all PHP, env `/tmp`, dan cron harian `/api/health/supabase` (`0 2 * * *`).
- [`.vercelignore`](.vercelignore): Mengecualikan `vendor/`, `node_modules/`, `.env`, dan cache/log lokal.

### Environment Variables Wajib di Vercel
Tambahkan variabel berikut di **Project Settings → Environment Variables** pada Dashboard Vercel:
- `APP_NAME`
- `APP_KEY`
- `APP_URL` *(URL domain deployment Vercel Anda)*
- `DB_CONNECTION` (`pgsql`)
- `DB_HOST` *(disarankan menggunakan host Supabase Pooler `*.pooler.supabase.com`)*
- `DB_PORT` (`6543` atau `5432`)
- `DB_DATABASE` (`postgres`)
- `DB_USERNAME`
- `DB_PASSWORD`
- `DB_SSLMODE` (`require`)
- `CRON_SECRET` *(string acak buatan sendiri untuk mengamankan `/api/health/supabase`)*

### Backup Keep-Alive di GitHub Actions
Workflow [`.github/workflows/supabase-keep-alive.yml`](.github/workflows/supabase-keep-alive.yml) berjalan otomatis setiap 3 hari (`0 2 */3 * *`) dan dapat dipicu manual lewat **Actions → Supabase Keep-Alive → Run workflow**. Tambahkan salah satu opsi berikut pada **GitHub Repository Secrets**:
- **Via Endpoint Vercel**: `APP_KEEP_ALIVE_URL` (`https://<domain-vercel-anda>/api/health/supabase`) + `CRON_SECRET` (nilai sama dengan Vercel)
- **Via Koneksi DB Langsung**: `SUPABASE_DB_URL` (URI pooler PostgreSQL Supabase)
