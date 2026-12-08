<?php
declare(strict_types=1);

namespace App\Controllers;

use Throwable;

/**
 * Dasar semua Controller. Di sini terkumpul fungsi pendukung aplikasi:
 * membaca permintaan (method, path, input, JSON), keamanan (header, sesi, CSRF),
 * status login admin, merender View, dan halaman error.
 *
 * Controller hanya menerima permintaan, meminta data ke Model, lalu menyerahkannya
 * ke View. Tidak ada SQL dan tidak ada HTML di sini (HTML ada di app/Views).
 */
abstract class Controller
{
    public function __construct(protected string $method, protected string $path)
    {
    }

    // ==================================================================
    // Siklus permintaan (dipanggil index.php)
    // ==================================================================

    /** Header keamanan untuk semua respons, lalu sesi dengan cookie aman (HttpOnly, SameSite=Lax). */
    public static function boot(): void
    {
        if (!headers_sent()) {
            header('X-Content-Type-Options: nosniff');
            header('X-Frame-Options: DENY');
            header('Referrer-Policy: strict-origin-when-cross-origin');
            header("Content-Security-Policy: default-src 'self'; "
                 . "img-src 'self' https://flagcdn.com https://upload.wikimedia.org data:; "
                 . "script-src 'self'; style-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
        }

        if (PHP_SAPI === 'cli' || session_status() !== PHP_SESSION_NONE) {
            return;
        }
        $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        session_name((string) config('session_name', 'f1_admin'));
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    /** Hentikan permintaan dengan halaman error (pengunjung) atau JSON (path /api/). */
    public static function abort(int $status, string $message, string $path = ''): never
    {
        if (!headers_sent()) {
            http_response_code($status);
        }

        if (str_starts_with($path, '/api/')) {
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode(['error' => $message], JSON_UNESCAPED_UNICODE);
            exit;
        }

        try {
            // Halaman error tidak menyentuh DB/sesi
            echo self::view('errors/error', ['status' => $status, 'message' => $message], [
                'title'  => 'Formula 1 — ' . $status,
                'topbar' => false,
            ], null, '');
        } catch (Throwable) {
            // Fallback terakhir bila tampilan error pun gagal dirender
            if (!headers_sent()) {
                header('Content-Type: text/plain; charset=utf-8');
            }
            echo $status . ' ' . $message;
        }
        exit;
    }

    // ==================================================================
    // Permintaan
    // ==================================================================

    /** Nilai dari form (POST). */
    protected function input(string $key, mixed $default = null): mixed
    {
        return $_POST[$key] ?? $default;
    }

    /** Nilai dari query string (?a=b). */
    protected function query(string $key, mixed $default = null): mixed
    {
        return $_GET[$key] ?? $default;
    }

    protected function header(string $name): ?string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        return isset($_SERVER[$key]) ? (string) $_SERVER[$key] : null;
    }

    /** Isi body JSON sebagai array (413 bila terlalu besar, 400 bila bukan JSON). */
    protected function jsonBody(int $maxBytes = 65536): array
    {
        $raw = file_get_contents('php://input', false, null, 0, $maxBytes + 1);
        if ($raw === false || strlen($raw) > $maxBytes) {
            self::abort(413, 'Request too large.', $this->path);
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            self::abort(400, 'Invalid request.', $this->path);
        }
        return $data;
    }

    // ==================================================================
    // Respons
    // ==================================================================

    /**
     * Tampilkan sebuah View di dalam layout.
     *
     * @param string $view nama view di app/Views, mis. 'pages/home'
     * @param array  $data variabel yang dikirim ke view
     * @param array  $meta pengaturan layout: title, active, css, js, topbar, footer, admin, section, nocache
     */
    protected function render(string $view, array $data = [], array $meta = []): void
    {
        echo self::view($view, $data, $meta, $this->admin(), $this->csrfToken());
    }

    /** Alihkan ke path aplikasi (mis. '/login'). */
    protected function redirect(string $path, int $status = 302): never
    {
        header('Location: ' . url($path), true, $status);
        exit;
    }

    /** Kirim JSON lalu hentikan. */
    protected function json(array $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /**
     * Render view ke dalam layout dan kirim header-nya. Halaman dirender lebih dulu
     * ke buffer, jadi bila template gagal tidak ada HTML setengah jadi yang terkirim.
     */
    private static function view(string $view, array $data, array $meta, ?array $admin, string $csrf): string
    {
        $meta += [
            'title'   => 'Formula 1 ' . config('season_year'),
            'active'  => '',          // path menu yang aktif, mis. '/tracks'
            'css'     => [],          // CSS tambahan (relatif terhadap assets/css)
            'js'      => ['script.js'],
            'topbar'  => true,        // tombol "Sign In" di sisi kanan header
            'footer'  => true,
            'admin'   => false,       // banner dasbor admin (user + Log out)
            'section' => '',          // bagian dasbor admin yang aktif: 'drivers' atau 'standings'
            'nocache' => false,
        ];
        $shared = ['currentAdmin' => $admin, 'csrfToken' => $csrf, 'seasonYear' => config('season_year')];

        $content = self::capture('/app/Views/' . $view . '.php', $data + $shared);
        $html    = self::capture('/app/Views/layouts/main.php', ['content' => $content, 'meta' => $meta] + $shared);

        if (!headers_sent()) {
            header('Content-Type: text/html; charset=utf-8');
            if ($meta['nocache'] || $meta['admin']) {
                header('Cache-Control: no-store');
            }
        }
        return $html;
    }

    private static function capture(string $file, array $vars): string
    {
        $level = ob_get_level();
        ob_start();
        try {
            (static function (string $__file, array $__vars): void {
                extract($__vars, EXTR_SKIP);
                require BASE_PATH . $__file;
            })($file, $vars);
            return (string) ob_get_clean();
        } catch (Throwable $e) {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            throw $e;
        }
    }

    // ==================================================================
    // Login admin, sesi, dan CSRF
    // ==================================================================

    /** @return array{id:int,username:string}|null admin yang sedang login */
    protected function admin(): ?array
    {
        $id = $_SESSION['admin_id'] ?? null;
        return $id ? ['id' => (int) $id, 'username' => (string) ($_SESSION['admin_user'] ?? '')] : null;
    }

    /** Halaman khusus admin: belum login -> alihkan ke /login. */
    protected function requireAdmin(): array
    {
        return $this->admin() ?? $this->redirect('/login');
    }

    /** Ganti id sesi dan kosongkan isinya (mencegah session fixation), lalu catat admin. */
    protected function signIn(int $id, string $username): void
    {
        session_regenerate_id(true);
        $_SESSION = ['admin_id' => $id, 'admin_user' => $username];
    }

    protected function signOut(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires'  => time() - 3600,
                'path'     => $p['path'],
                'domain'   => $p['domain'],
                'secure'   => $p['secure'],
                'httponly' => $p['httponly'],
                'samesite' => $p['samesite'] ?: 'Lax',
            ]);
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    /** Sedang dikunci karena terlalu banyak percobaan login gagal? */
    protected function loginLocked(): bool
    {
        return (int) ($_SESSION['login_lock_until'] ?? 0) > time();
    }

    protected function recordLoginFailure(): void
    {
        $fails = (int) ($_SESSION['login_fails'] ?? 0) + 1;
        if ($fails >= (int) config('login_max_fails', 5)) {
            $_SESSION['login_lock_until'] = time() + (int) config('login_lock_seconds', 60);
            $fails = 0;
        }
        $_SESSION['login_fails'] = $fails;
    }

    /** Token CSRF: dipasang di form/header, dicocokkan di sisi server. */
    protected function csrfToken(): string
    {
        $token = $_SESSION['csrf'] ?? null;
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $_SESSION['csrf'] = $token;
        }
        return $token;
    }

    protected function csrfValid(mixed $token): bool
    {
        return is_string($token) && $token !== '' && hash_equals((string) ($_SESSION['csrf'] ?? ''), $token);
    }
}
