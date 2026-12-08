<?php
declare(strict_types=1);

namespace App\Models;

/**
 * Klasemen pembalap dan konstruktor. Total dan peringkat dihitung database lewat
 * view v_driver_standings dan v_constructor_standings. Juga mengelola data
 * klasemennya (round lomba dan hasil lomba) untuk dasbor admin.
 */
final class Standing extends Model
{
    public const MAX_POINTS = 60;   // batas atas poin satu pembalap dalam satu round
    public const MAX_ROUNDS = 100;

    /** @return array<int, array{id:int,name:string,is_sprint:int}> kolom ronde, urut kalender */
    public static function rounds(int $seasonId): array
    {
        return self::rows(
            'SELECT id, name, is_sprint FROM rounds WHERE season_id = ? ORDER BY round_no',
            [$seasonId]
        );
    }

    /** @return array{last_round:?string,grand_prix_count:int,sprint_count:int} */
    public static function summary(int $seasonId): array
    {
        $row = self::row(
            'SELECT (SELECT name FROM rounds WHERE season_id = ? ORDER BY round_no DESC LIMIT 1) AS last_round,
                    COALESCE(SUM(is_sprint = 0), 0) AS grand_prix_count,
                    COALESCE(SUM(is_sprint = 1), 0) AS sprint_count
               FROM rounds
              WHERE season_id = ?',
            [$seasonId, $seasonId]
        );
        return [
            'last_round'       => $row['last_round'],
            'grand_prix_count' => (int) $row['grand_prix_count'],
            'sprint_count'     => (int) $row['sprint_count'],
        ];
    }

    public static function drivers(int $seasonId): array
    {
        return self::rows(
            'SELECT position, entry_id, car_number, driver, driver_wiki, country_code, nationality,
                    team_slug, team, total_points
               FROM v_driver_standings
              WHERE season_id = ?
           ORDER BY position, driver',
            [$seasonId]
        );
    }

    public static function constructors(int $seasonId): array
    {
        return self::rows(
            "SELECT s.position, s.team_id, s.team_slug, s.team, s.team_wiki, s.engine, s.total_points,
                    (SELECT GROUP_CONCAT(e.car_number ORDER BY e.status SEPARATOR ' / ')
                       FROM entries e
                      WHERE e.team_id = s.team_id AND e.season_id = s.season_id AND e.kind = 'full_time') AS cars
               FROM v_constructor_standings s
              WHERE s.season_id = ?
           ORDER BY s.position, s.team",
            [$seasonId]
        );
    }

    /**
     * Poin pembalap per ronde: $grid[entry_id][round_id] = ['points' => n, 'is_top' => bool]
     * is_top = skor tertinggi ronde itu (sel emas).
     */
    public static function driverGrid(int $seasonId): array
    {
        return self::grid(
            'SELECT r.entry_id AS id, r.round_id, r.points,
                    (r.points > 0 AND r.points = MAX(r.points) OVER (PARTITION BY r.round_id)) AS is_top
               FROM race_results r
               JOIN rounds ro ON ro.id = r.round_id
              WHERE ro.season_id = ?',
            $seasonId
        );
    }

    /** Poin tim per ronde: $grid[team_id][round_id] = ['points' => n, 'is_top' => bool] */
    public static function constructorGrid(int $seasonId): array
    {
        return self::grid(
            'SELECT p.team_id AS id, p.round_id, p.points,
                    (p.points > 0 AND p.points = MAX(p.points) OVER (PARTITION BY p.round_id)) AS is_top
               FROM v_constructor_round_points p
              WHERE p.season_id = ?',
            $seasonId
        );
    }

    // ------------------------------------------------------------------
    // Pengelolaan data klasemen (dasbor admin)
    // ------------------------------------------------------------------

    /**
     * Round musim ini untuk admin, urut kalender.
     *
     * @return array<int, array{id:int,no:int,name:string,sprint:bool,trackId:?int,track:string,scored:int}>
     *         scored = jumlah pembalap yang sudah punya hasil di round itu
     */
    public static function adminRounds(int $seasonId): array
    {
        $rows = self::rows(
            'SELECT r.id, r.round_no, r.name, r.is_sprint, r.track_id, t.grand_prix AS track,
                    (SELECT COUNT(*) FROM race_results x WHERE x.round_id = r.id) AS scored
               FROM rounds r
          LEFT JOIN tracks t ON t.id = r.track_id
              WHERE r.season_id = ?
           ORDER BY r.round_no',
            [$seasonId]
        );
        return array_map(static fn(array $r): array => [
            'id'      => (int) $r['id'],
            'no'      => (int) $r['round_no'],
            'name'    => $r['name'],
            'sprint'  => (bool) $r['is_sprint'],
            'trackId' => $r['track_id'] === null ? null : (int) $r['track_id'],
            'track'   => (string) ($r['track'] ?? ''),
            'scored'  => (int) $r['scored'],
        ], $rows);
    }

    /**
     * Pembalap full time (yang masuk klasemen), urut tim lalu First/Second.
     *
     * @return array<int, array{id:int,no:int,name:string,teamKey:string,team:string}>
     */
    public static function adminDrivers(int $seasonId): array
    {
        $rows = self::rows(
            "SELECT e.id, e.car_number, d.name, t.slug, t.name AS team
               FROM entries e
               JOIN drivers d ON d.id = e.driver_id
               JOIN teams   t ON t.id = e.team_id
              WHERE e.season_id = ? AND e.kind = 'full_time'
           ORDER BY t.id, e.status",
            [$seasonId]
        );
        return array_map(static fn(array $r): array => [
            'id' => (int) $r['id'], 'no' => (int) $r['car_number'], 'name' => $r['name'],
            'teamKey' => $r['slug'], 'team' => $r['team'],
        ], $rows);
    }

    /** @return array<int, array<int,int>> [round_id][entry_id] => poin */
    public static function adminResults(int $seasonId): array
    {
        $out = [];
        foreach (self::rows(
            'SELECT x.round_id, x.entry_id, x.points
               FROM race_results x JOIN rounds r ON r.id = x.round_id
              WHERE r.season_id = ?',
            [$seasonId]
        ) as $r) {
            $out[(int) $r['round_id']][(int) $r['entry_id']] = (int) $r['points'];
        }
        return $out;
    }

    /** Tambah round di akhir kalender. @return int id round baru @throws ValidationException */
    public static function addRound(int $seasonId, array $input): int
    {
        $clean = self::validateRound($input, $seasonId, null);
        try {
            return (int) self::transaction(static function () use ($seasonId, $clean): int {
                $next = (int) self::row('SELECT COALESCE(MAX(round_no), 0) + 1 AS n FROM rounds WHERE season_id = ?', [$seasonId])['n'];
                if ($next > self::MAX_ROUNDS) {
                    throw new ValidationException(['form' => 'A season can have at most ' . self::MAX_ROUNDS . ' rounds.']);
                }
                self::run(
                    'INSERT INTO rounds (season_id, round_no, name, is_sprint, track_id) VALUES (?, ?, ?, ?, ?)',
                    [$seasonId, $next, $clean['name'], $clean['sprint'], $clean['trackId']]
                );
                return self::lastId();
            });
        } catch (\PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1062) {
                throw new ValidationException(['form' => 'Another round was added at the same time. Please try again.']);
            }
            throw $e;
        }
    }

    /** Ubah nama, jenis (GP/sprint), dan sirkuit round. @return bool false bila round tidak ada */
    public static function updateRound(int $seasonId, int $id, array $input): bool
    {
        if (self::findRound($seasonId, $id) === null) {
            return false;
        }
        $clean = self::validateRound($input, $seasonId, $id);
        self::run(
            'UPDATE rounds SET name = ?, is_sprint = ?, track_id = ? WHERE id = ? AND season_id = ?',
            [$clean['name'], $clean['sprint'], $clean['trackId'], $id, $seasonId]
        );
        return true;
    }

    /** Hapus round beserta semua hasilnya (race_results ikut terhapus). @return bool false bila tidak ada */
    public static function deleteRound(int $seasonId, int $id): bool
    {
        return self::run('DELETE FROM rounds WHERE id = ? AND season_id = ?', [$id, $seasonId]) > 0;
    }

    /** Geser round satu posisi di kalender. @param int $dir -1 naik, +1 turun. @return bool false bila round tidak ada */
    public static function moveRound(int $seasonId, int $id, int $dir): bool
    {
        $ids = array_column(self::rows('SELECT id FROM rounds WHERE season_id = ? ORDER BY round_no', [$seasonId]), 'id');
        $ids = array_map('intval', $ids);
        $at  = array_search($id, $ids, true);
        if ($at === false) {
            return false;
        }
        $other = $ids[$at + ($dir < 0 ? -1 : 1)] ?? null;
        if ($other === null) {
            return true;   // sudah di ujung: tidak ada yang digeser
        }
        self::transaction(static function () use ($id, $other): void {
            $a = (int) self::row('SELECT round_no FROM rounds WHERE id = ?', [$id])['round_no'];
            $b = (int) self::row('SELECT round_no FROM rounds WHERE id = ?', [$other])['round_no'];
            // round_no unik per musim, jadi tukar lewat nilai sementara 0
            self::run('UPDATE rounds SET round_no = 0 WHERE id = ?', [$id]);
            self::run('UPDATE rounds SET round_no = ? WHERE id = ?', [$a, $other]);
            self::run('UPDATE rounds SET round_no = ? WHERE id = ?', [$b, $id]);
        });
        return true;
    }

    /**
     * Ganti seluruh hasil sebuah round. Pembalap yang tidak disertakan dianggap
     * tidak punya hasil di round itu.
     *
     * @param array<int, mixed> $results daftar ['entry_id' => int, 'points' => int]
     * @return int|null jumlah hasil tersimpan, null bila round tidak ada
     * @throws ValidationException
     */
    public static function saveResults(int $seasonId, int $roundId, array $results): ?int
    {
        if (self::findRound($seasonId, $roundId) === null) {
            return null;
        }
        $valid = array_map('intval', array_column(
            self::rows("SELECT id FROM entries WHERE season_id = ? AND kind = 'full_time'", [$seasonId]),
            'id'
        ));

        $clean = [];
        foreach ($results as $row) {
            $entryId = is_array($row) ? filter_var($row['entry_id'] ?? null, FILTER_VALIDATE_INT) : false;
            $points  = is_array($row)
                ? filter_var($row['points'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => self::MAX_POINTS]])
                : false;
            if ($entryId === false || !in_array($entryId, $valid, true)) {
                throw new ValidationException(['form' => 'The results include a driver who is not in the full-time grid.']);
            }
            if ($points === false) {
                throw new ValidationException(['form' => 'Points must be whole numbers from 0 to ' . self::MAX_POINTS . '.']);
            }
            if (isset($clean[$entryId])) {
                throw new ValidationException(['form' => 'A driver appears more than once in the results.']);
            }
            $clean[$entryId] = $points;
        }

        self::transaction(static function () use ($roundId, $clean): void {
            self::run('DELETE FROM race_results WHERE round_id = ?', [$roundId]);
            foreach ($clean as $entryId => $points) {
                self::run('INSERT INTO race_results (round_id, entry_id, points) VALUES (?, ?, ?)', [$roundId, $entryId, $points]);
            }
        });
        return count($clean);
    }

    private static function findRound(int $seasonId, int $id): ?array
    {
        return self::row('SELECT id FROM rounds WHERE id = ? AND season_id = ?', [$id, $seasonId]);
    }

    /** @return array{name:string,sprint:int,trackId:?int} @throws ValidationException */
    private static function validateRound(array $in, int $seasonId, ?int $editingId): array
    {
        $errors = [];

        $name = trim((string) ($in['name'] ?? ''));
        if ($name === '') {
            $errors['name'] = 'Enter the round name, e.g. "Monaco" or "Monaco Sprint".';
        } elseif (mb_strlen($name) > 60) {
            $errors['name'] = 'The name must be 60 characters or fewer.';
        } elseif (preg_match('/[\x00-\x1F\x7F]/', $name)) {
            $errors['name'] = 'The name contains invalid characters.';
        } elseif (self::row('SELECT id FROM rounds WHERE season_id = ? AND name = ? AND id <> ?', [$seasonId, $name, $editingId ?? 0])) {
            $errors['name'] = 'Another round already has this name.';
        }

        $trackId = null;
        $rawTrack = $in['trackId'] ?? null;
        if ($rawTrack !== null && $rawTrack !== '') {
            $trackId = filter_var($rawTrack, FILTER_VALIDATE_INT);
            if ($trackId === false || self::row('SELECT id FROM tracks WHERE id = ?', [$trackId]) === null) {
                $errors['track'] = 'Choose a circuit from the list.';
                $trackId = null;
            }
        }

        if ($errors) {
            throw new ValidationException($errors);
        }
        return ['name' => $name, 'sprint' => !empty($in['sprint']) ? 1 : 0, 'trackId' => $trackId];
    }

    private static function grid(string $sql, int $seasonId): array
    {
        $grid = [];
        foreach (self::rows($sql, [$seasonId]) as $c) {
            $grid[(int) $c['id']][(int) $c['round_id']] = [
                'points' => (int) $c['points'],
                'is_top' => (bool) $c['is_top'],
            ];
        }
        return $grid;
    }
}
