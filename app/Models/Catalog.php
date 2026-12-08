<?php
declare(strict_types=1);

namespace App\Models;

use RuntimeException;

/**
 * Data acuan musim: musim, statistik beranda, tim, negara, sirkuit, dan tabel poin.
 * (Dulu terpisah menjadi Season, Stat, Team, Country, Track, dan PointsSystem.)
 */
final class Catalog extends Model
{
    /** Kategori sirkuit (kolom tracks.category) => judul bagian di halaman Tracks. */
    public const TRACK_CATEGORIES = ['main' => 'Main Tracks', 'bonus' => 'Bonus Tracks'];

    private static ?int $seasonId = null;

    // ---- Musim ------------------------------------------------------------

    public static function year(): int
    {
        return (int) config('season_year');
    }

    /** Id baris seasons untuk tahun yang sedang ditampilkan. */
    public static function seasonId(): int
    {
        if (self::$seasonId === null) {
            $row = self::row('SELECT id FROM seasons WHERE year = ?', [self::year()]);
            if (!$row) {
                throw new RuntimeException('Season ' . self::year() . ' not found. Did you import database/f1_2026.sql?');
            }
            self::$seasonId = (int) $row['id'];
        }
        return self::$seasonId;
    }

    /** @return array{teams:int,fulltime_drivers:int,main_tracks:int,engine_suppliers:int} kartu statistik beranda */
    public static function homeStats(): array
    {
        $row = self::row(
            "SELECT (SELECT COUNT(*) FROM teams)                                              AS teams,
                    (SELECT COUNT(*) FROM entries WHERE season_id = ? AND kind = 'full_time') AS fulltime_drivers,
                    (SELECT COUNT(*) FROM tracks  WHERE category = 'main')                    AS main_tracks,
                    (SELECT COUNT(*) FROM engines)                                            AS engine_suppliers",
            [self::seasonId()]
        );
        return array_map('intval', $row);
    }

    // ---- Tim --------------------------------------------------------------

    /** @return array<int, array{slug:string,name:string,engine:string,wiki_url:?string}> urut seperti tampilan website */
    public static function teams(): array
    {
        return self::rows(
            'SELECT t.slug, t.name, g.name AS engine, t.wiki_url
               FROM teams t
               JOIN engines g ON g.id = t.engine_id
           ORDER BY t.id'
        );
    }

    /** @return array{id:int,name:string}|null */
    public static function teamBySlug(string $slug): ?array
    {
        return self::row('SELECT id, name FROM teams WHERE slug = ?', [$slug]);
    }

    // ---- Negara -----------------------------------------------------------

    /** @return array<int, array{code:string,name:string}> kode ISO 2 huruf (sama dengan flagcdn.com) */
    public static function countries(): array
    {
        return self::rows('SELECT code, name FROM countries ORDER BY name');
    }

    public static function countryExists(string $code): bool
    {
        return self::row('SELECT code FROM countries WHERE code = ?', [strtolower($code)]) !== null;
    }

    // ---- Sirkuit ----------------------------------------------------------

    /** @return array<int, array{heading:string,tracks:array}> sirkuit utama dan bonus */
    public static function tracks(): array
    {
        $sections = [];
        foreach (self::TRACK_CATEGORIES as $category => $heading) {
            $sections[] = ['heading' => $heading, 'tracks' => self::rows(
                "SELECT grand_prix, circuit, wiki_url,
                        COALESCE(
                            CONCAT(CAST(length_km AS CHAR),
                                   IF(length_alt_km IS NULL, '', CONCAT(' / ', CAST(length_alt_km AS CHAR)))),
                            '—') AS length_text
                   FROM tracks
                  WHERE category = ?
               ORDER BY id",
                [$category]
            )];
        }
        return $sections;
    }

    /** @return array<int, array{id:int,grand_prix:string,circuit:string}> semua sirkuit, untuk pilihan di admin */
    public static function trackOptions(): array
    {
        return array_map(static fn(array $t): array => [
            'id' => (int) $t['id'], 'grand_prix' => $t['grand_prix'], 'circuit' => $t['circuit'],
        ], self::rows('SELECT id, grand_prix, circuit FROM tracks ORDER BY id'));
    }

    // ---- Tabel poin -------------------------------------------------------

    /** @return array<int, array{label:string,feature_points:int,sprint_points:int,is_position:bool}> */
    public static function pointsSystem(): array
    {
        $rows = self::rows(
            "SELECT CASE category
                        WHEN 'position'      THEN CAST(position AS CHAR)
                        WHEN 'pole_position' THEN 'Pole Position'
                        ELSE 'Fastest Lap'
                    END AS label,
                    category = 'position' AS is_position,
                    feature_points, sprint_points
               FROM points_system
           ORDER BY id"
        );
        return array_map(static fn(array $r): array => [
            'label'          => $r['label'],
            'feature_points' => (int) $r['feature_points'],
            'sprint_points'  => (int) $r['sprint_points'],
            'is_position'    => (bool) $r['is_position'],
        ], $rows);
    }
}
