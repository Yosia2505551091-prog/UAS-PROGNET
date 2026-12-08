<?php
/**
 * Fungsi bantu global, dimuat oleh index.php.
 *
 *  - Umum   : config(), base_url()
 *  - Tampilan: e(), url(), asset(), safe_url(), flag_img(), nav_items(),
 *              standings_head(), points_cells(), pos_class()
 *
 * Tidak ada akses database di sini.
 */
declare(strict_types=1);

/** Nilai pengaturan dari config/app.php (dibaca sekali), mis. config('season_year'). */
function config(string $key, mixed $default = null): mixed
{
    static $values = null;
    $values ??= require BASE_PATH . '/config/app.php';
    return $values[$key] ?? $default;
}

/**
 * Awalan URL aplikasi: '' bila situs ada di akar domain (f1-website.test), atau
 * '/f1-website' bila dibuka lewat http://localhost/f1-website/. Dibandingkan
 * dengan DOCUMENT_ROOT; cadangannya folder SCRIPT_NAME.
 */
function base_url(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }
    $root = rtrim(str_replace('\\', '/', (string) realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''))), '/');
    $app  = str_replace('\\', '/', (string) realpath(BASE_PATH));
    if ($root !== '' && strncasecmp($app, $root, strlen($root)) === 0) {
        return $base = rtrim(substr($app, strlen($root)), '/');
    }
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return $base = ($dir === '.' ? '' : $dir);
}

// ----------------------------------------------------------------------
// Tampilan
// ----------------------------------------------------------------------

/** Escape untuk HTML (teks maupun atribut). */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** URL aplikasi, mis. url('/tracks') -> '/f1-website/tracks' atau '/tracks'. */
function url(string $path = '/'): string
{
    return base_url() . '/' . ltrim($path, '/');
}

/** URL file di assets/css, assets/js, atau assets/img (gambar), dengan ?v=waktu-ubah supaya cache ikut segar. */
function asset(string $file): string
{
    $dir  = str_ends_with($file, '.css') ? 'css' : (str_ends_with($file, '.js') ? 'js' : 'img');
    $path = BASE_PATH . '/assets/' . $dir . '/' . $file;
    $v    = is_file($path) ? (int) filemtime($path) : 0;
    return url('/assets/' . $dir . '/' . $file) . '?v=' . $v;
}

/** URL untuk atribut href yang berasal dari data: hanya http(s), selain itu '#'. */
function safe_url(?string $url): string
{
    return ($url !== null && preg_match('~^https?://~i', $url)) ? e($url) : '#';
}

/** Gambar bendera dari flagcdn.com (kode ISO 2 huruf). */
function flag_img(string $code, string $title = ''): string
{
    $code = strtolower($code);
    if (!preg_match('/^[a-z]{2}$/', $code)) {
        return '';
    }
    return '<img class="flag" src="https://flagcdn.com/w20/' . $code . '.png" alt=""'
         . ($title !== '' ? ' title="' . e($title) . '"' : '') . '>';
}

/** Menu navigasi utama: path => label. */
function nav_items(): array
{
    return [
        '/'          => 'Main Page',
        '/fulltime'  => 'Full Time Entries',
        '/reserves'  => 'Reserves Entries',
        '/tracks'    => 'Tracks',
        '/standings' => 'Standings',
    ];
}

// ----------------------------------------------------------------------
// Potongan tampilan tabel klasemen
// ----------------------------------------------------------------------

/** Baris judul tabel klasemen: Pos | nama | ronde... | Total */
function standings_head(string $nameLabel, array $rounds): string
{
    $h = '<tr><th class="col-pos">Pos</th><th class="col-name">' . e($nameLabel) . '</th>';
    foreach ($rounds as $r) {
        $h .= '<th class="round' . ($r['is_sprint'] ? ' sprint' : '') . '" scope="col"><span>' . e($r['name']) . '</span></th>';
    }
    return $h . '<th class="col-total">Total</th></tr>';
}

/** Sel poin tiap ronde: kosong ditulis "–", emas bila skor tertinggi ronde itu. */
function points_cells(array $rounds, array $cells): string
{
    $out = '';
    foreach ($rounds as $r) {
        $cell    = $cells[(int) $r['id']] ?? null;
        $points  = $cell['points'] ?? 0;
        $classes = [];
        if ($r['is_sprint']) {
            $classes[] = 'sprint';
        }
        if ($cell && $cell['is_top']) {
            $classes[] = 'top';
        } elseif ($points === 0) {
            $classes[] = 'zero';
        }
        $out .= '<td class="' . implode(' ', $classes) . '">' . ($points === 0 ? '–' : $points) . '</td>';
    }
    return $out;
}

/** Kelas warna medali untuk posisi 1-3. */
function pos_class(int $position): string
{
    return $position >= 1 && $position <= 3 ? ' p' . $position : '';
}
