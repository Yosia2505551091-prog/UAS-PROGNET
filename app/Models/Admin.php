<?php
declare(strict_types=1);

namespace App\Models;

/** Akun admin (tabel admin_users). Password hanya disimpan sebagai hash. */
final class Admin extends Model
{
    /** @return array{id:int,username:string,password_hash:string}|null */
    public static function findByUsername(string $username): ?array
    {
        return self::row(
            'SELECT id, username, password_hash FROM admin_users WHERE username = ? LIMIT 1',
            [$username]
        );
    }

    public static function count(): int
    {
        return (int) (self::row('SELECT COUNT(*) AS n FROM admin_users')['n'] ?? 0);
    }

    public static function touchLogin(int $id): void
    {
        self::run('UPDATE admin_users SET last_login_at = CURRENT_TIMESTAMP WHERE id = ?', [$id]);
    }

    public static function updateHash(int $id, string $hash): void
    {
        self::run('UPDATE admin_users SET password_hash = ? WHERE id = ?', [$hash, $id]);
    }

    /** Buat akun, atau ganti password bila username sudah ada (dipakai tools/create_admin.php). */
    public static function save(string $username, string $hash): void
    {
        self::run(
            'INSERT INTO admin_users (username, password_hash) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash)',
            [$username, $hash]
        );
    }
}
