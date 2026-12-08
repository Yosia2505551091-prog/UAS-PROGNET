<?php
/**
 * FRONT CONTROLLER - satu-satunya pintu masuk aplikasi.
 *
 * Semua permintaan (yang bukan file statis seperti CSS/JS) diarahkan ke sini oleh
 * .htaccess. Alur MVC:
 *
 *   index.php (router, config/app.php) -> Controller -> Model (database)
 *                                              |
 *                                              +-> View (app/Views) -> Response
 */
declare(strict_types=1);

use App\Controllers\Controller;

define('BASE_PATH', __DIR__);

// Server bawaan PHP (php -S ... index.php): layani file statis apa adanya,
// tapi jangan buka kode aplikasi (setara aturan di .htaccess).
if (PHP_SAPI === 'cli-server') {
    $uri = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
    if (preg_match('~^/(app|config|database|tools)(/|$)|^/db\.php$~', $uri)) {
        http_response_code(403);
        exit('Forbidden');
    }
    if ($uri !== '/' && is_file(BASE_PATH . $uri) && !str_ends_with($uri, '.php')) {
        return false;
    }
}

// Autoloader sederhana: namespace App\Foo\Bar -> app/Foo/Bar.php
spl_autoload_register(static function (string $class): void {
    if (strncmp($class, 'App\\', 4) === 0) {
        $file = BASE_PATH . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

// Fungsi bantu: config(), base_url(), url(), asset(), e(), safe_url(), ...
require BASE_PATH . '/app/helpers.php';

// ---- Permintaan: metode + path relatif terhadap folder aplikasi --------------
$base   = base_url();
$path   = rawurldecode((string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'));
if ($base !== '' && ($path === $base || str_starts_with($path, $base . '/'))) {
    $path = substr($path, strlen($base));
}
$path   = '/' . trim((string) preg_replace('~/+~', '/', $path), '/');
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$method = $method === 'HEAD' ? 'GET' : $method;

// ---- Router -------------------------------------------------------------------
try {
    Controller::boot();

    // Alamat lama (mis. /fulltime.php) -> alamat baru, dengan pengalihan permanen
    $redirects = config('redirects', []);
    if ($method === 'GET' && isset($redirects[$path])) {
        header('Location: ' . url($redirects[$path]), true, 301);
        exit;
    }

    $allowed = [];
    foreach (config('routes', []) as [$routeMethod, $routePath, $handler]) {
        if ($routePath !== $path) {
            continue;
        }
        $allowed[] = $routeMethod;
        if ($routeMethod === $method) {
            [$class, $action] = $handler;
            (new $class($method, $path))->$action();
            exit;
        }
    }

    if ($allowed) {
        header('Allow: ' . implode(', ', array_unique($allowed)));
        Controller::abort(405, 'Method not allowed.', $path);
    }
    Controller::abort(404, 'Page not found.', $path);
} catch (Throwable $e) {
    error_log('[f1] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    Controller::abort(500, 'Something went wrong. Please try again in a moment.', $path);
}
