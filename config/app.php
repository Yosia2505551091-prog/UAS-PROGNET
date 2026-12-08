<?php
/**
 * Pengaturan aplikasi + tabel rute. Kredensial database ada di db.php.
 */

use App\Controllers\AdminController;
use App\Controllers\SiteController;

return [
    // Musim yang ditampilkan situs (harus ada di tabel seasons)
    'season_year' => 2026,

    // Nama cookie sesi admin
    'session_name' => 'f1_admin',

    // Pembatasan login: kunci sementara setelah beberapa kali gagal berturut-turut
    'login_max_fails'    => 5,
    'login_lock_seconds' => 60,

    // Tabel rute: [metode, path, [Controller::class, 'aksi']]
    // Path relatif terhadap folder aplikasi, jadi benar di f1-website.test maupun localhost/f1-website/
    'routes' => [
        // Halaman publik
        ['GET',  '/',          [SiteController::class,  'home']],
        ['GET',  '/fulltime',  [SiteController::class,  'fulltime']],
        ['GET',  '/reserves',  [SiteController::class,  'reserves']],
        ['GET',  '/tracks',    [SiteController::class,  'tracks']],
        ['GET',  '/standings', [SiteController::class,  'standings']],

        // Autentikasi admin
        ['GET',  '/login',     [AdminController::class, 'showLogin']],
        ['POST', '/login',     [AdminController::class, 'login']],
        ['POST', '/logout',    [AdminController::class, 'logout']],

        // Dasbor admin dan API-nya
        ['GET',  '/admin',           [AdminController::class, 'dashboard']],
        ['GET',  '/admin/standings', [AdminController::class, 'standingsPage']],
        ['GET',  '/api/drivers', [AdminController::class, 'apiList']],
        ['POST', '/api/drivers', [AdminController::class, 'apiMutate']],
        ['GET',  '/api/standings', [AdminController::class, 'standingsList']],
        ['POST', '/api/standings', [AdminController::class, 'standingsMutate']],
    ],

    // Alamat lama (versi .php) -> alamat baru, supaya bookmark lama tetap jalan
    'redirects' => [
        '/index.php'     => '/',
        '/fulltime.php'  => '/fulltime',
        '/reserves.php'  => '/reserves',
        '/tracks.php'    => '/tracks',
        '/standings.php' => '/standings',
        '/login.php'     => '/login',
        '/admin.php'     => '/admin',
    ],
];
