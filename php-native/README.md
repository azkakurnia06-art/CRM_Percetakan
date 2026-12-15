# CetakPro CRM — Mini CRM Percetakan (Versi PHP Native + PDO MySQL)

Aplikasi **Mini CRM (Customer Relationship Management)** bertema **bisnis percetakan** (*offset printing, digital printing, kemasan custom, large format, dan merchandise*) yang dibangun menggunakan **PHP 8+ Native**, **PDO MySQL / MariaDB**, **Tailwind CSS**, dan **Chart.js** tanpa Node.js atau framework berat.

Struktur data, relasi, hak akses multi-role (**Admin & Sales**), serta logika konversi otomatis mengikuti **Briefing Proyek Semester & Struktur Data Standar Mini CRM (Slide 1–4)** tanpa redundansi data.

---

## Fitur Utama

- **Autentikasi & Keamanan PHP Native**:
  - Login menggunakan `password_verify()` (`bcrypt`), PHP `$_SESSION` HTTP-only cookie, validasi status akun (`aktif` / `nonaktif`), pencatatan `last_login`, proteksi CSRF token pada semua form `POST`, serta prepared statements PDO untuk mencegah SQL Injection.
  - **Multi-Role RBAC**:
    - **Admin**: akses seluruh data Contact, Lead, Follow-up, Laporan global + Export CSV, serta menu **Manajemen Pengguna** (`pengguna.php`).
    - **Sales**: akses data Contact, Lead, Pipeline, Follow-up, dan Laporan milik sendiri (menu Pengguna otomatis disembunyikan dan diblokir `403`).
- **Tampilan Modern Dual-Theme (Light Royal Blue & Dark Deep Teal)**:
  - Floating sidebar dengan **Curved Active Tab**, profil user, badge jumlah follow-up aktif, dan tombol **Mode Ikon**.
  - **Toggle Light/Dark Mode** di header (tersimpan di `localStorage`).
  - **Global Search** live (AJAX ke `api/search.php`).
- **Dashboard Analitik Percetakan (`dashboard.php`)**:
  - Hero Banner workshop percetakan + jam real-time + 2 kartu ringkasan melayang (**Potensi Aktif** & **Win Rate**).
  - 4 KPI Sparkline Cards (termasuk kartu peringatan **Perlu Perhatian** bernuansa peach + ikon `i`).
  - Grafik **Dual-Area Chart** (*Tren Potensi Pipeline vs Omzet Won*), **Donut Ring Win Rate**, kartu ber-tab **Top Klien Cetak | Layanan Teratas**, kartu **Profil Sales/Admin**, dan **Kalender Follow-up 7-hari interaktif**.
- **Logika Bisnis Otomatis (MySQL Transaction)**:
  - **Lead `Won` → Contact otomatis jadi `Customer`** (`lifecycle_status` berubah dalam 1 transaksi atomik).
  - **Lead `Lost`** wajib mengisi `lost_reason` dan tetap tersimpan sebagai riwayat evaluasi.
  - **Follow-up pertama** pada Lead `New` otomatis menaikkan status ke `Contacted`.
- **Export Laporan ke CSV (`export_csv.php`)** berformat UTF-8 BOM agar langsung rapi saat dibuka di Microsoft Excel.

---

## Struktur Folder (`php-native/`)

```text
php-native/
├── assets/
│   ├── css/app.css               # Styling Light/Dark Deep Teal & mode ikon sidebar
│   ├── images/printing-hero.jpg  # Banner foto workshop percetakan
│   └── js/app.js                 # Theme toggle, sidebar mode, global search AJAX & modal
├── config/
│   ├── config.php                # Kredensial database MySQL (DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS)
│   └── database.php              # Koneksi PDO MySQL singleton & generator kode CNT/LD
├── database/
│   ├── schema_mysql.sql          # Skema 4 tabel MySQL + Foreign Keys + data awal percetakan
│   └── seed.php                  # Skrip CLI/Web untuk inisialisasi & reset database
├── includes/
│   ├── auth.php                  # Session, RBAC (require_auth/require_admin), CSRF & Flash Toast
│   ├── constants.php             # Katalog produk cetak, industri, sumber, & warna pipeline
│   ├── helpers.php               # XSS escape e(), format Rupiah, tanggal Indonesia, badge
│   ├── lead_actions.php          # Handler POST Lead & transaksi konversi Won -> Customer
│   ├── layout_start.php          # Layout HTML, Curved Sidebar & Top Header
│   └── layout_end.php            # Flash Toast & script inisialisasi
├── api/
│   ├── search.php                # Endpoint JSON Global Search
│   ├── contact_detail.php        # Endpoint JSON Detail Contact + daftar Leads
│   └── lead_detail.php           # Endpoint JSON Detail Lead + riwayat Follow-ups
├── index.php                     # Redirect ke dashboard.php / login.php
├── login.php                     # Halaman Login Multi-Role + tombol akun demo cepat
├── logout.php                    # Proses logout & hapus sesi
├── dashboard.php                 # Dashboard utama
├── contacts.php                  # CRUD Master Contacts (Prospect & Customer)
├── leads.php                     # CRUD Leads (Tampilan Tabel) + Modal Detail & Quick Follow-up
├── pipeline.php                  # Papan Kanban Sales Pipeline 5 tahap
├── followups.php                 # CRUD Follow-up (Semua Riwayat & Jadwal Mendatang)
├── laporan.php                   # Analitik Penjualan, Grafik Chart.js & Riwayat Lost
├── export_csv.php                # Download laporan penjualan format CSV
└── pengguna.php                  # Manajemen Pengguna Admin & Sales (Khusus Admin)
```

---

## Cara Menjalankan (XAMPP / Laravel Herd / MAMP / PHP Built-in Server)

### 1. Siapkan Database MySQL
Pilih salah satu cara berikut:
- **Cara A (phpMyAdmin / TablePlus):**
  1. Jalankan server **MySQL / MariaDB** di XAMPP, MAMP, Herd, atau Laragon.
  2. Buka **phpMyAdmin** → tab **Import** → pilih file [`database/schema_mysql.sql`](database/schema_mysql.sql) → klik **Go / Import**.
  3. Database `cetakpro_crm` beserta 4 tabel (`users`, `contacts`, `leads`, `followups`) dan data awal percetakan langsung siap dipakai.
- **Cara B (CLI PHP Seeder):**
  ```bash
  cd php-native
  php database/seed.php
  ```

### 2. Sesuaikan Koneksi Database (Jika Perlu)
Buka [`config/config.php`](config/config.php) dan sesuaikan dengan konfigurasi MySQL lokal Anda:
```php
define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') ?: '3306');      // MAMP biasanya 8889
define('DB_NAME', getenv('DB_NAME') ?: 'cetakpro_crm');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? (string) getenv('DB_PASS') : ''); // MAMP biasanya 'root'
```

### 3. Jalankan Aplikasi PHP Native
- **Menggunakan PHP Built-in Server (paling cepat di Mac/Windows):**
  ```bash
  cd php-native
  php -S 127.0.0.1:8000
  ```
  Lalu buka browser ke **`http://127.0.0.1:8000`**.
- **Atau via XAMPP / MAMP:** salin folder `php-native` ke dalam `htdocs/cetakpro-crm`, lalu buka `http://localhost/cetakpro-crm`.
- **Atau via Laravel Herd:** link folder `php-native` via `herd link cetakpro-crm` dan buka `http://cetakpro-crm.test`.

---

## Akun Demo Siap Pakai

Password semua akun demo: **`password123`**

| Nama Lengkap | Username | Email | Role | Status |
| --- | --- | --- | --- | --- |
| Budi Santoso | `admin` | `admin@cetakpro.id` | **Admin** | `aktif` |
| Rina Kusuma | `rina.sales` | `rina@cetakpro.id` | **Sales** | `aktif` |
| Dimas Pratama | `dimas.sales` | `dimas@cetakpro.id` | **Sales** | `aktif` |
| Sari Wulandari | `sari.sales` | `sari@cetakpro.id` | **Sales** | `nonaktif` (uji penolakan login) |
