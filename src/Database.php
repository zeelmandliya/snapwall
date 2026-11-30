<?php
declare(strict_types=1);

final class Database
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }
        $path = Env::path('DB_PATH', 'database/database.sqlite');
        $dir = dirname($path);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $pdo = new PDO('sqlite:' . $path, null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');   // wait up to 5s instead of failing when another upload writes
        $pdo->exec('PRAGMA journal_mode = WAL');    // readers (the TV) do not block writers (uploads)

        // schema.sql uses CREATE TABLE IF NOT EXISTS, so this is safe to run on every start
        $pdo->exec((string) file_get_contents(ROOT . '/database/schema.sql'));

        // Upgrade databases created before per-photo timers existed.
        $cols = array_column($pdo->query('PRAGMA table_info(photos)')->fetchAll(), 'name');
        if (!in_array('duration_seconds', $cols, true)) {
            try {
                $pdo->exec('ALTER TABLE photos ADD COLUMN duration_seconds INTEGER');
            } catch (PDOException $e) {
                // another request added the column first
            }
        }

        return self::$pdo = $pdo;
    }
}
