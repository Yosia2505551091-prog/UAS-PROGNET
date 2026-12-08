<?php
/**
 * Membuat (atau mengganti password) akun admin dari command line.
 *
 *   php tools/create_admin.php                 -> menanyakan username dan password
 *   php tools/create_admin.php admin           -> menanyakan password
 *
 * Password tidak pernah disimpan, hanya hash dari password_hash().
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden');
}

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/app/helpers.php';
require BASE_PATH . '/app/Models/Model.php';
require BASE_PATH . '/app/Models/Admin.php';

use App\Models\Admin;

function ask(string $prompt, bool $hidden = false): string
{
    fwrite(STDOUT, $prompt);
    if ($hidden && stream_isatty(STDIN) && stripos(PHP_OS, 'WIN') !== 0 && function_exists('shell_exec')) {
        shell_exec('stty -echo');
        $value = (string) fgets(STDIN);
        shell_exec('stty echo');
        fwrite(STDOUT, "\n");
    } else {
        $value = (string) fgets(STDIN);
    }
    return trim($value);
}

$username = $argv[1] ?? ask('Username: ');
if ($username === '' || strlen($username) > 50) {
    fwrite(STDERR, "Username must be 1-50 characters.\n");
    exit(1);
}

$password = ask('Password (min. 8 characters): ', true);
if (strlen($password) < 8) {
    fwrite(STDERR, "Password must be at least 8 characters.\n");
    exit(1);
}
if (strlen($password) > 72) {
    fwrite(STDERR, "Password must be 72 characters or fewer (bcrypt limit).\n");
    exit(1);
}
if ($password !== ask('Repeat password: ', true)) {
    fwrite(STDERR, "Passwords do not match.\n");
    exit(1);
}

Admin::save($username, password_hash($password, PASSWORD_DEFAULT));

echo "Admin account '{$username}' is ready.\n";
