<?php
declare(strict_types=1);

/** Tiny .env reader. Real environment variables win over the file. */
final class Env
{
    private static array $vars = [];

    public static function load(string $file): void
    {
        if (!is_file($file)) {
            return;
        }
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            self::$vars[trim($key)] = trim($value, " \t\"'");
        }
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        $real = getenv($key);
        if ($real !== false && $real !== '') {
            return $real;
        }
        return self::$vars[$key] ?? $default;
    }

    public static function int(string $key, int $default): int
    {
        $v = self::get($key);
        return ($v !== null && ctype_digit($v)) ? (int) $v : $default;
    }

    /** Resolve a path setting; relative paths are relative to the project root. */
    public static function path(string $key, string $default): string
    {
        $p = (string) self::get($key, $default);
        if ($p !== '' && ($p[0] === '/' || preg_match('/^[A-Za-z]:[\\\\\/]/', $p))) {
            return $p;
        }
        return ROOT . '/' . $p;
    }
}
