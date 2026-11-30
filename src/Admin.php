<?php
declare(strict_types=1);

/** The organiser account. Signs in on the same page as visitors, using ADMIN_EMAIL + ADMIN_PASSWORD from .env. */
final class Admin
{
    public const MAX_ATTEMPTS = 5;
    public const LOCK_MINUTES = 15;

    public static function email(): string
    {
        return strtolower(trim((string) Env::get('ADMIN_EMAIL', 'admin@example.com')));
    }

    public static function isAdminEmail(string $email): bool
    {
        $admin = self::email();
        return $admin !== '' && hash_equals($admin, strtolower(trim($email)));
    }

    /** Admin sign-in stays off until the placeholder password is replaced. */
    public static function configured(): bool
    {
        $pw = (string) Env::get('ADMIN_PASSWORD', '');
        return $pw !== '' && $pw !== 'change-me';
    }

    public static function check(): bool
    {
        return !empty($_SESSION['is_admin']);
    }

    /** @return array{ok:bool,error?:string} */
    public static function login(string $secret): array
    {
        if (!self::configured()) {
            return ['ok' => false, 'error' => 'Admin sign-in is switched off until ADMIN_PASSWORD is set in .env.'];
        }

        $pdo = Database::pdo();
        $ip = VisitorService::ipHash();
        $st = $pdo->prepare('SELECT attempts, locked_until FROM admin_throttle WHERE ip_hash = ?');
        $st->execute([$ip]);
        $row = $st->fetch();
        if ($row && $row['locked_until'] !== null && $row['locked_until'] > now()) {
            return ['ok' => false, 'error' => 'Too many attempts. Try again in ' . self::LOCK_MINUTES . ' minutes.'];
        }

        if (hash_equals((string) Env::get('ADMIN_PASSWORD', ''), $secret)) {
            $pdo->prepare('DELETE FROM admin_throttle WHERE ip_hash = ?')->execute([$ip]);
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_regenerate_id(true);
            }
            $_SESSION['is_admin'] = true;
            unset($_SESSION['visitor_id']);
            return ['ok' => true];
        }

        $pdo->prepare(
            'INSERT INTO admin_throttle (ip_hash, attempts, locked_until) VALUES (?, 1, NULL)
             ON CONFLICT(ip_hash) DO UPDATE SET attempts = attempts + 1,
               locked_until = CASE WHEN attempts + 1 >= ? THEN ? ELSE locked_until END'
        )->execute([$ip, self::MAX_ATTEMPTS, now(self::LOCK_MINUTES * 60)]);
        return ['ok' => false, 'error' => 'Email or password is not right.'];
    }

    public static function logout(): void
    {
        unset($_SESSION['is_admin']);
    }
}
