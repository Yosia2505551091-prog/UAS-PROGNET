<?php
declare(strict_types=1);

namespace App\Models;

use PDO;
use RuntimeException;

/**
 * Induk semua Model: satu koneksi PDO (dari db.php) dan pembungkus query
 * berparameter. Satu-satunya tempat yang berbicara langsung dengan database.
 */
abstract class Model
{
    private static ?PDO $pdo = null;

    /** Koneksi tunggal. db.php milik Anda dimuat di sini supaya $pdo-nya menjadi variabel lokal. */
    protected static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $pdo = null;
            require BASE_PATH . '/db.php';   // db.php mengisi $pdo
            if (!$pdo instanceof PDO) {
                throw new RuntimeException('db.php did not create a $pdo connection.');
            }
            self::$pdo = $pdo;
        }
        return self::$pdo;
    }

    /** SELECT banyak baris. Nilai dikirim terpisah lewat $params (prepared statement). */
    protected static function rows(string $sql, array $params = []): array
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        return $st->fetchAll();
    }

    /** SELECT satu baris, atau null bila tidak ada. */
    protected static function row(string $sql, array $params = []): ?array
    {
        return self::rows($sql, $params)[0] ?? null;
    }

    /** INSERT / UPDATE / DELETE; mengembalikan jumlah baris yang terpengaruh. */
    protected static function run(string $sql, array $params = []): int
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        return $st->rowCount();
    }

    /** Id hasil INSERT terakhir (juga untuk upsert yang memakai LAST_INSERT_ID(id)). */
    protected static function lastId(): int
    {
        return (int) self::row('SELECT LAST_INSERT_ID() AS id')['id'];
    }

    /** Jalankan $work dalam satu transaksi: commit bila selesai, rollback bila ada error. */
    protected static function transaction(callable $work): mixed
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $result = $work();
            $pdo->commit();
            return $result;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}

/**
 * Dilempar Model (Entry, Standing) bila input tidak lolos validasi. $errors berbentuk
 * ['field' => 'pesan']; API admin mengubahnya menjadi respons 422.
 */
final class ValidationException extends RuntimeException
{
    /** @param array<string,string> $errors */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('Validation failed.');
    }
}
