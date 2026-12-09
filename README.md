# UAS-PROGNET

Website informasi musim Formula 1 2026: daftar pembalap full time dan reserve, sirkuit, serta
klasemen pembalap dan konstruktor. Admin dapat mengelola data pembalap dan klasemen lewat dasbor.

## Gambaran umum sistem

Website ini dibuat dengan PHP 8.1+ dan MySQL/MariaDB, memakai pola **MVC tanpa framework**. Seluruh
data (pembalap, tim, sirkuit, round, hasil lomba) disimpan di database, dan halaman HTML dibuat oleh
PHP dari data tersebut. Klasemen dihitung oleh database lewat view SQL, sehingga setiap perubahan
dari admin langsung tampil di halaman publik.

Alur satu request:

```
Browser → index.php (router) → Controller → Model → database
                                   ↓
                              View + layout → HTML → Browser
```

- **Model** (`app/Models/`): membaca dan menulis database lewat PDO dengan prepared statement.
- **View** (`app/Views/`): HTML dengan sedikit `echo`, tanpa logika bisnis.
- **Controller** (`app/Controllers/`): menerima request, memanggil Model, lalu merender View atau
  mengirim JSON untuk API.
- **Router**: ada di `index.php`, membaca daftar rute dari `config/app.php`.

## Fitur utama

**Halaman publik**
- Beranda: statistik musim (jumlah tim, pembalap, trek, pemasok mesin) dan kartu tim.
- Full Time Entries dan Reserves Entries: tabel pembalap berwarna per tim, dengan kotak cari.
- Tracks: sirkuit utama dan bonus beserta panjang lintasan, dengan kotak cari.
- Standings: klasemen pembalap dan konstruktor per round, dengan skor tertinggi tiap round
  ditandai, round sprint dibedakan, pemecah seri (countback), dan tabel poin.
- Header menempel di atas saat halaman digulir, dengan logo di kiri dan tombol **Sign In**.

**Dasbor admin** (perlu login)
- Kelola pembalap: tambah, ubah, dan hapus entri full time atau reserve, dengan validasi nomor
  mobil dan slot First/Second, serta Undo setelah menghapus.
- Kelola standings: tambah, ubah, hapus, dan urutkan round, lalu isi hasil lomba. Poin terisi
  otomatis dari posisi finis, pole position, dan fastest lap.
- Header admin tersendiri yang hanya memuat menu pengelolaan.

**Keamanan**
- Prepared statements, escaping output, token CSRF, dan hash password bcrypt.
- Cookie sesi HttpOnly dan SameSite=Lax, ID sesi dibuat ulang saat login.
- Login dikunci 60 detik setelah 5 kali gagal berturut-turut.
- Header keamanan (CSP, X-Frame-Options, dan lainnya). Folder internal dan `db.php` tidak dapat
  dibuka lewat URL.

## Instalasi

**Kebutuhan:** PHP 8.1+ (ekstensi `pdo_mysql` dan `mbstring`), MySQL 8.0.16+ atau MariaDB 10.5+,
dan Apache dengan `mod_rewrite` (atau server bawaan PHP untuk uji coba). Cara ini diuji dengan
Laragon.

1. **Letakkan proyek** di `C:\laragon\www\f1-website`, lalu jalankan **Start All** di Laragon.
2. **Impor database.** Buka HeidiSQL atau phpMyAdmin, lalu impor satu file `database/f1_2026.sql`.
   Atau lewat terminal:
   ```bash
   mysql -u root -p < database/f1_2026.sql
   ```
   File ini membuat database `f1_2026` beserta tabel, view, dan data awal. **Peringatan:** tabel
   lama dengan nama yang sama akan dihapus dan dibuat ulang.
3. **Cek `db.php`.** Sesuaikan host, nama database, user, dan password dengan server Anda.
4. **Buat akun admin** (lihat bagian Tools di bawah):
   ```bash
   php tools/create_admin.php admin
   ```
5. **Buka website** di `http://f1-website.test/` (Auto Virtual Hosts Laragon) atau
   `http://localhost/f1-website/`.


## Cara menggunakan tools

### `tools/create_admin.php`

Membuat akun admin, atau mengganti password akun yang sudah ada. Hanya dapat dijalankan dari
command line, dan password disimpan sebagai hash.

```bash
php tools/create_admin.php            # menanyakan username lalu password
php tools/create_admin.php admin      # username "admin", menanyakan password
```

- Username 1–50 karakter.
- Password 8–72 karakter, diketik dua kali untuk konfirmasi.
- Bila username sudah ada, password-nya diganti.

### Memakai dasbor admin

1. Klik **Sign In** di header (`/login`), lalu masuk dengan akun yang dibuat di atas.
2. **Drivers** (`/admin`): tambah, ubah, atau hapus pembalap.
3. **Standings** (`/admin/standings`):
   - **Add round**: isi nama (misalnya `Monaco` atau `Monaco Sprint`), jenis Grand Prix atau
     Sprint, dan sirkuit (opsional). Round baru masuk di akhir kalender.
   - **Results**: isi posisi finis, centang pole position dan fastest lap bila perlu, lalu simpan.
     Poin terhitung otomatis dari tabel poin. Kosongkan baris untuk pembalap yang tidak ikut.
   - **Edit**, tombol panah naik dan turun (mengubah urutan kalender), dan **Delete**. Menghapus
     round ikut menghapus hasilnya.
4. Buka halaman **Standings** publik untuk melihat klasemen yang sudah diperbarui.

## Struktur folder

```
f1-website/
├── index.php                 Pintu masuk: autoloader, router, penanganan error
├── .htaccess                 Pengalihan ke index.php dan pemblokiran folder internal (Apache)
├── .gitattributes            Pengaturan file mana yang tidak dilacak untuk Git  
├── db.php                    Koneksi database (host, nama database, user, password)
├── README.md                 Dokumen ini
├── config/
│   └── app.php               Pengaturan (musim, sesi, batas login) dan daftar rute
├── app/
│   ├── helpers.php           Fungsi bantu: config(), url(), asset(), e(), dan lainnya
│   ├── Controllers/
│   │   ├── Controller.php        Dasar: request, sesi, CSRF, login, render, halaman error
│   │   ├── SiteController.php    Halaman publik
│   │   └── AdminController.php   Login, dasbor, dan API JSON (/api/drivers, /api/standings)
│   ├── Models/
│   │   ├── Model.php             Koneksi PDO dan pembungkus query
│   │   ├── Catalog.php           Musim, tim, negara, sirkuit, tabel poin, statistik beranda
│   │   ├── Entry.php             Pembalap dan entri full time/reserve beserta validasinya
│   │   ├── Standing.php          Klasemen, round, dan hasil lomba
│   │   └── Admin.php             Akun admin
│   └── Views/
│       ├── layouts/main.php      Kerangka halaman: header publik dan admin, footer
│       ├── pages/                home, drivers, tracks, standings
│       ├── auth/login.php        Halaman Sign In
│       ├── admin/                dashboard, standings
│       └── errors/error.php      Halaman 404, 405, dan 500
├── assets/
│   ├── css/                  style.css, standings.css, admin.css
│   ├── js/                   script.js, login.js, admin.js, admin-standings.js
│   └── img/                  Tempat logo sipf1.png
├── database/
│   └── f1_2026.sql           Skema, view klasemen, dan data awal (satu file)
└── tools/
    └── create_admin.php      Membuat atau mengganti akun admin
```

