<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Models\Catalog;
use App\Models\Entry;
use App\Models\Standing;

/** Semua halaman publik: beranda, pembalap, sirkuit, klasemen. */
final class SiteController extends Controller
{
    /** GET / : beranda (hero, statistik, kartu tim, tautan cepat) */
    public function home(): void
    {
        $year = Catalog::year();

        $this->render('pages/home', [
            'year'  => $year,
            'stats' => Catalog::homeStats(),
            'teams' => Catalog::teams(),
        ], [
            'title'  => "Formula 1 $year — Home",
            'active' => '/',
        ]);
    }

    /** GET /fulltime */
    public function fulltime(): void
    {
        $year = Catalog::year();

        $this->render('pages/drivers', [
            'year' => $year,
            'list' => 'fulltime',
            'rows' => Entry::fulltime(Catalog::seasonId()),
        ], [
            'title'  => "Formula 1 $year Full Time Entries",
            'active' => '/fulltime',
        ]);
    }

    /** GET /reserves */
    public function reserves(): void
    {
        $year = Catalog::year();

        $this->render('pages/drivers', [
            'year' => $year,
            'list' => 'reserves',
            'rows' => Entry::reserves(Catalog::seasonId()),
        ], [
            'title'  => "Formula 1 $year Reserves",
            'active' => '/reserves',
        ]);
    }

    /** GET /tracks : sirkuit utama dan bonus */
    public function tracks(): void
    {
        $year = Catalog::year();

        $this->render('pages/tracks', [
            'year'     => $year,
            'sections' => Catalog::tracks(),
        ], [
            'title'  => "Formula 1 $year Tracks",
            'active' => '/tracks',
        ]);
    }

    /** GET /standings : klasemen pembalap, konstruktor, dan sistem poin */
    public function standings(): void
    {
        $sid  = Catalog::seasonId();
        $year = Catalog::year();

        $this->render('pages/standings', [
            'year'            => $year,
            'rounds'          => Standing::rounds($sid),
            'summary'         => Standing::summary($sid),
            'drivers'         => Standing::drivers($sid),
            'constructors'    => Standing::constructors($sid),
            'driverGrid'      => Standing::driverGrid($sid),
            'constructorGrid' => Standing::constructorGrid($sid),
            'pointsSystem'    => Catalog::pointsSystem(),
        ], [
            'title'  => "Formula 1 $year Standings",
            'active' => '/standings',
            'css'    => ['standings.css'],
        ]);
    }
}
