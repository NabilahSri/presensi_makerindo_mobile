# Panduan Developer — Presensi Makerindo (Server & Web)

## 1. Prasyarat Lingkungan

- **PHP** `^8.5` (ekstensi SQLite aktif; `pdo_sqlite`, `sqlite3`, `mbstring`, `xml`, `ctype`, `iconv`, `intl`)
- **Composer** 2.x
- **Node.js** `v20+` (disarankan `v22`) & **NPM** `v10+`
- **Git** & **GitHub CLI (`gh`)** (opsional `gitleaks` untuk pemindaian secret sebelum commit)

## 2. Setup Awal

Dari root workspace `main`:

```powershell
# 1. Aktifkan git hooks & periksa tooling (sekali saja)
.\scripts\setup-dev.ps1

# 2. Setup server (composer install, .env, key:generate, sqlite migrate, npm install & build)
.\scripts\setup.ps1
```

## 3. Menjalankan Aplikasi Lokal

Cukup jalankan server Laravel langsung dari `apps/server`:

```powershell
cd apps/server
php artisan serve
```

*(Atau dari root `main`: `php apps/server/artisan serve`. Laravel memuat CSS lewat `@vite` dari `public/build/` yang ter-gitignore, jadi setelah `npm run build` dijalankan saat setup, Web Portal dan API langsung berjalan tanpa perlu menjalankan `npm` terus-menerus.)*

**Saat mengedit UI/Frontend** (file **Blade di `resources/views/`**, CSS di `resources/css/`, atau JS di `resources/js/` — Tailwind CSS v4 memindai class dari seluruh `.blade.php`):

```bash
# Di dalam apps/server:
npm run dev      # Vite HMR saat mengedit Blade/CSS/JS
npm run build    # Compile aset produksi Tailwind CSS v4 + Vite ke public/build/

# Atau dari root main untuk menjalankan artisan serve + queue + pail + vite bersamaan:
.\scripts\dev.ps1
```

## 4. Perintah Kualitas & Pengujian

Jalankan perintah berikut dari dalam `apps/server`:

```bash
cd apps/server

# Cek gaya kode PSR-12 (Laravel Pint)
php vendor/bin/pint --test

# Perbaiki gaya kode otomatis
php vendor/bin/pint

# Jalankan seluruh test suite PHPUnit
php artisan test

# Build aset produksi Vite + Tailwind CSS v4 (wajib saat setup awal atau ada perubahan Blade/CSS/JS)
npm run build
```

Untuk verifikasi penuh sebelum membuka Pull Request ke `staging-main`:

```powershell
.\scripts\pre-pr-check.ps1
```

## 5. Alur Branching Singkat

1. Sinkronkan branch baru dari `origin/staging-main`: `.\scripts\dev-sync.ps1 feat/<topik>`
2. Commit atomik dengan format Conventional Commits tanpa atribusi AI.
3. Jalankan `.\scripts\pre-pr-check.ps1`, push branch, dan buka PR ke `staging-main`.
4. Setelah QC selesai, buat Promotion PR ke `main` dengan `.\scripts\promote.ps1`.
