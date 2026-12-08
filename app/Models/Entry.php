<?php
declare(strict_types=1);

namespace App\Models;

use PDOException;

/**
 * Entri = pembalap yang terdaftar di sebuah tim pada sebuah musim, sebagai
 * 'full_time' (First/Second) atau 'reserve'. Berisi semua aturan bisnisnya:
 * validasi, nomor unik di grid full time, dan satu First + satu Second per tim.
 * Juga mengurus tabel drivers (orangnya).
 */
final class Entry extends Model
{
    /** Kode di UI (admin.js) <-> kode di database */
    public const KIND_TO_UI   = ['full_time' => 'ft', 'reserve' => 'res'];
    public const KIND_FROM_UI = ['ft' => 'full_time', 'res' => 'reserve'];

    private const STATUS_BY_KIND = ['full_time' => ['First', 'Second'], 'reserve' => ['Reserve']];

    // ------------------------------------------------------------------
    // Pembacaan untuk halaman publik
    // ------------------------------------------------------------------

    /** Halaman Full Time Entries (tim urut seperti website, First sebelum Second). */
    public static function fulltime(int $seasonId): array
    {
        return self::rows(
            'SELECT car_number, driver, driver_wiki, country_code, nationality,
                    team_id, team_slug, team, engine, status
               FROM v_fulltime_entries
              WHERE season_id = ?
           ORDER BY team_id, status',
            [$seasonId]
        );
    }

    /** Halaman Reserves; tim dikelompokkan sesuai urutan kemunculan pertamanya. */
    public static function reserves(int $seasonId): array
    {
        return self::rows(
            'SELECT team_slug, team, car_number, driver, driver_wiki, country_code, nationality, status
               FROM v_reserve_entries
              WHERE season_id = ?
           ORDER BY MIN(entry_id) OVER (PARTITION BY team_id), entry_id',
            [$seasonId]
        );
    }

    // ------------------------------------------------------------------
    // Pembacaan untuk dasbor admin
    // ------------------------------------------------------------------

    /**
     * Semua entri dalam bentuk yang dipakai admin.js.
     *
     * @return array<int, array{id:int,kind:string,teamKey:string,no:string,name:string,flag:string,nat:string,status:string,wiki:string}>
     */
    public static function adminList(int $seasonId): array
    {
        $rows = self::rows(
            'SELECT e.id, e.kind, e.car_number, e.status,
                    d.name, d.wiki_url, c.code AS flag, c.name AS nat, t.slug AS team_key
               FROM entries e
               JOIN drivers   d ON d.id = e.driver_id
               JOIN countries c ON c.code = d.country_code
               JOIN teams     t ON t.id = e.team_id
              WHERE e.season_id = ?
           ORDER BY MIN(e.id) OVER (PARTITION BY e.kind, e.team_id), e.id',
            [$seasonId]
        );

        return array_map(static fn(array $r): array => [
            'id'      => (int) $r['id'],
            'kind'    => self::KIND_TO_UI[$r['kind']],
            'teamKey' => $r['team_key'],
            'no'      => (string) $r['car_number'],
            'name'    => $r['name'],
            'flag'    => $r['flag'],
            'nat'     => $r['nat'],
            'status'  => $r['status'],
            'wiki'    => (string) ($r['wiki_url'] ?? ''),
        ], $rows);
    }

    /** @return array{id:int,kind:string}|null */
    public static function find(int $id, int $seasonId): ?array
    {
        return self::row('SELECT id, kind FROM entries WHERE id = ? AND season_id = ?', [$id, $seasonId]);
    }

    // ------------------------------------------------------------------
    // Menulis (dipanggil lewat API admin)
    // ------------------------------------------------------------------

    /**
     * Tambah entri baru (pembalap dibuat atau dipakai ulang bila namanya sudah ada).
     *
     * @param string $kind 'ft' atau 'res' (kode UI)
     * @return int id entri baru
     * @throws ValidationException
     */
    public static function create(int $seasonId, string $kind, array $input): int
    {
        $dbKind = self::KIND_FROM_UI[$kind] ?? null;
        if ($dbKind === null) {
            throw new ValidationException(['form' => 'Invalid list.']);
        }

        $clean = self::validate($input, $dbKind, $seasonId, null);

        try {
            return (int) self::transaction(static function () use ($seasonId, $dbKind, $clean): int {
                $driverId = self::upsertDriver($clean['name'], $clean['flag'], $clean['wiki']);
                self::run(
                    'INSERT INTO entries (season_id, driver_id, team_id, kind, status, car_number) VALUES (?, ?, ?, ?, ?, ?)',
                    [$seasonId, $driverId, $clean['team']['id'], $dbKind, $clean['status'], $clean['no']]
                );
                return self::lastId();
            });
        } catch (PDOException $e) {
            throw new ValidationException(self::duplicateErrors($e, $clean) ?? self::rethrow($e));
        }
    }

    /**
     * Ubah entri. Nama, negara, dan link Wikipedia milik pembalap (ikut berubah di
     * semua entrinya); tim, status, dan nomor milik entri.
     *
     * @return bool false bila entri tidak ada
     * @throws ValidationException
     */
    public static function update(int $seasonId, int $id, array $input): bool
    {
        $entry = self::find($id, $seasonId);
        if ($entry === null) {
            return false;
        }

        $clean = self::validate($input, $entry['kind'], $seasonId, $id);

        try {
            self::run(
                'UPDATE entries e JOIN drivers d ON d.id = e.driver_id
                    SET d.name = ?, d.country_code = ?, d.wiki_url = ?,
                        e.team_id = ?, e.status = ?, e.car_number = ?
                  WHERE e.id = ?',
                [$clean['name'], $clean['flag'], $clean['wiki'], $clean['team']['id'], $clean['status'], $clean['no'], $id]
            );
        } catch (PDOException $e) {
            throw new ValidationException(self::duplicateErrors($e, $clean) ?? self::rethrow($e));
        }
        return true;
    }

    /**
     * Hapus entri (dan pembalap yang jadi tidak punya entri).
     *
     * @return string 'deleted' | 'missing' | 'has_results' (sudah punya poin di klasemen)
     */
    public static function delete(int $seasonId, int $id): string
    {
        try {
            $gone = (int) self::transaction(static function () use ($seasonId, $id): int {
                $gone = self::run('DELETE FROM entries WHERE id = ? AND season_id = ?', [$id, $seasonId]);
                self::deleteOrphanDrivers();
                return $gone;
            });
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1451) {   // masih direferensikan race_results
                return 'has_results';
            }
            throw $e;
        }
        return $gone > 0 ? 'deleted' : 'missing';
    }

    // ------------------------------------------------------------------
    // Pembalap sebagai orang (tabel drivers)
    // ------------------------------------------------------------------

    /**
     * Buat pembalap, atau pakai ulang bila namanya sudah ada (satu orang bisa
     * punya beberapa entri, mis. full time di satu tim dan reserve di tim lain).
     *
     * @return int id pembalap
     */
    private static function upsertDriver(string $name, string $countryCode, ?string $wikiUrl): int
    {
        self::run(
            'INSERT INTO drivers (name, country_code, wiki_url) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id), country_code = VALUES(country_code), wiki_url = VALUES(wiki_url)',
            [$name, $countryCode, $wikiUrl]
        );
        return self::lastId();
    }

    /** Buang pembalap yang sudah tidak punya entri. */
    private static function deleteOrphanDrivers(): int
    {
        return self::run('DELETE d FROM drivers d LEFT JOIN entries e ON e.driver_id = d.id WHERE e.id IS NULL');
    }

    // ------------------------------------------------------------------
    // Validasi (aturan bisnis)
    // ------------------------------------------------------------------

    /**
     * @param string   $kind      'full_time' | 'reserve'
     * @param int|null $editingId id entri yang sedang diubah (dikecualikan dari cek bentrok)
     * @return array{name:string,no:int,wiki:?string,team:array,flag:string,status:string} data bersih
     * @throws ValidationException bila ada yang tidak lolos
     */
    public static function validate(array $in, string $kind, int $seasonId, ?int $editingId): array
    {
        $errors = [];

        $name = trim((string) ($in['name'] ?? ''));
        if ($name === '') {
            $errors['name'] = "Enter the driver's name.";
        } elseif (mb_strlen($name) > 100) {
            $errors['name'] = 'The name must be 100 characters or fewer.';
        } elseif (preg_match('/[\x00-\x1F\x7F]/', $name)) {
            $errors['name'] = 'The name contains invalid characters.';
        }

        $no = filter_var((string) ($in['no'] ?? ''), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 99]]);
        if ($no === false) {
            $errors['no'] = 'Enter a number from 1 to 99.';
        }

        $wiki = trim((string) ($in['wiki'] ?? ''));
        if ($wiki === '') {
            $wiki = null;
        } elseif (!preg_match('~^https?://\S+$~i', $wiki) || !filter_var($wiki, FILTER_VALIDATE_URL) || strlen($wiki) > 255) {
            $errors['wiki'] = 'Enter a full link that starts with http:// or https://.';
        }

        $team = Catalog::teamBySlug((string) ($in['teamKey'] ?? ''));
        if ($team === null) {
            $errors['team'] = 'Choose a team.';
        }

        $flag = strtolower((string) ($in['flag'] ?? ''));
        if (!Catalog::countryExists($flag)) {
            $errors['nat'] = 'Choose a nationality.';
        }

        $status = (string) ($in['status'] ?? '');
        if (!in_array($status, self::STATUS_BY_KIND[$kind], true)) {
            $errors['status'] = 'Choose a valid status.';
        }

        // Aturan grid full time: nomor unik, satu First + satu Second per tim
        if ($kind === 'full_time') {
            if (!isset($errors['no'])) {
                $clash = self::row(
                    "SELECT d.name FROM entries e JOIN drivers d ON d.id = e.driver_id
                      WHERE e.season_id = ? AND e.kind = 'full_time' AND e.car_number = ? AND e.id <> ? LIMIT 1",
                    [$seasonId, $no, $editingId ?? 0]
                );
                if ($clash) {
                    $errors['no'] = 'Number ' . $no . ' already belongs to ' . $clash['name'] . '.';
                }
            }
            if (!isset($errors['status']) && $team !== null) {
                $slot = self::row(
                    "SELECT d.name FROM entries e JOIN drivers d ON d.id = e.driver_id
                      WHERE e.season_id = ? AND e.kind = 'full_time' AND e.team_id = ? AND e.status = ? AND e.id <> ? LIMIT 1",
                    [$seasonId, $team['id'], $status, $editingId ?? 0]
                );
                if ($slot) {
                    $errors['status'] = $team['name'] . ' already has a ' . $status . ' driver (' . $slot['name'] . ').';
                }
            }
        }

        if ($errors) {
            throw new ValidationException($errors);
        }

        return ['name' => $name, 'no' => $no, 'wiki' => $wiki, 'team' => $team, 'flag' => $flag, 'status' => $status];
    }

    /** Terjemahkan error duplikat dari database (kunci UNIQUE) menjadi pesan per field. */
    private static function duplicateErrors(PDOException $e, array $clean): ?array
    {
        if (($e->errorInfo[1] ?? 0) !== 1062) {
            return null;
        }
        $msg = $e->getMessage();
        if (str_contains($msg, 'uq_entry_ft_number')) {
            return ['no' => 'That number is already used by another full-time driver.'];
        }
        if (str_contains($msg, 'uq_entry_ft_slot')) {
            return ['status' => 'That team already has a driver with this status.'];
        }
        if (str_contains($msg, 'uq_entry_person_team')) {
            return ['name' => $clean['name'] . ' is already listed under ' . ($clean['team']['name'] ?? 'that team') . '.'];
        }
        if (str_contains($msg, 'uq_drivers_name')) {
            return ['name' => 'Another driver already has that name.'];
        }
        return ['form' => 'That entry already exists.'];
    }

    /** Error database yang bukan duplikat tidak boleh ditelan: lempar ulang. */
    private static function rethrow(PDOException $e): never
    {
        throw $e;
    }
}
