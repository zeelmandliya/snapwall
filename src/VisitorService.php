<?php
declare(strict_types=1);

/**
 * Visitor identity: email is the unique key, PIN proves it, cookie skips login on the same device.
 * Accounts are created explicitly with register(); login() never creates one.
 * Name is only used to greet the visitor (the screen shows photos only, no names).
 */
final class VisitorService
{
    public const MAX_ATTEMPTS  = 5;
    public const LOCK_MINUTES  = 15;
    public const REMEMBER_DAYS = 30;
    public const COOKIE        = 'snap_remember';

    /**
     * Create an account. The visitor is signed in by the caller afterwards.
     * @return array{ok:bool,error?:string,visitor?:array}
     */
    public static function register(string $name, string $email, string $pin): array
    {
        $email = strtolower(trim($email));
        $name  = self::cleanName($name);

        if (!Settings::bool('registration_open')) {
            return self::fail('New accounts are closed right now.');
        }
        if ($name === '') {
            return self::fail('Add your name so we can show it with your photos.');
        }
        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return self::fail('Enter a valid email address.');
        }
        if (Admin::isAdminEmail($email)) {
            return self::fail('That email address is reserved. Use a different one.');
        }
        if (!preg_match('/^\d{4}$/', $pin)) {
            return self::fail('The PIN must be exactly 4 digits.');
        }

        $pdo = Database::pdo();
        try {
            $pdo->prepare('INSERT INTO visitors (name, email, pin_hash, created_at) VALUES (?, ?, ?, ?)')
                ->execute([$name, $email, password_hash($pin, PASSWORD_DEFAULT), now()]);
        } catch (PDOException $e) {
            // The UNIQUE index on email also protects against two sign-ups at the same instant.
            if ($e->getCode() === '23000') {
                return self::fail('An account with this email already exists. Sign in instead.');
            }
            throw $e;
        }
        return ['ok' => true, 'visitor' => self::find((int) $pdo->lastInsertId())];
    }

    /** @return array{ok:bool,error?:string,visitor?:array} */
    public static function login(string $email, string $pin): array
    {
        $email = strtolower(trim($email));
        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return self::fail('Enter a valid email address.');
        }
        if (!preg_match('/^\d{4}$/', $pin)) {
            return self::fail('The PIN must be exactly 4 digits.');
        }

        $st = Database::pdo()->prepare('SELECT * FROM visitors WHERE email = ?');
        $st->execute([$email]);
        $visitor = $st->fetch();
        if (!$visitor) {
            return self::fail('Email or PIN is not right.');   // same wording as a wrong PIN
        }
        return self::verify($visitor, $pin);
    }

    private static function verify(array $visitor, string $pin): array
    {
        $pdo = Database::pdo();

        if ($visitor['locked_until'] !== null && $visitor['locked_until'] > now()) {
            return self::fail('Too many wrong PINs. Try again in ' . self::LOCK_MINUTES . ' minutes.');
        }

        if (!password_verify($pin, $visitor['pin_hash'])) {
            // Increment in SQL so two simultaneous guesses cannot both read the same old count.
            $st = $pdo->prepare(
                'UPDATE visitors SET failed_attempts = failed_attempts + 1,
                   locked_until = CASE WHEN failed_attempts + 1 >= ? THEN ? ELSE locked_until END
                 WHERE id = ?'
            );
            $st->execute([self::MAX_ATTEMPTS, now(self::LOCK_MINUTES * 60), $visitor['id']]);
            return self::fail('Email or PIN is not right.');
        }

        $pdo->prepare('UPDATE visitors SET failed_attempts = 0, locked_until = NULL WHERE id = ?')
            ->execute([$visitor['id']]);
        return ['ok' => true, 'visitor' => $visitor];
    }

    public static function find(int $id): ?array
    {
        $st = Database::pdo()->prepare('SELECT * FROM visitors WHERE id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    // ---------- sessions and remember-me ----------

    public static function signIn(array $visitor, bool $remember): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        unset($_SESSION['is_admin']);   // one role per browser session
        $_SESSION['visitor_id'] = (int) $visitor['id'];
        if ($remember) {
            self::setRememberCookie(self::createRememberToken((int) $visitor['id']));
        }
    }

    public static function current(): ?array
    {
        $id = $_SESSION['visitor_id'] ?? null;
        if ($id) {
            $v = self::find((int) $id);
            if ($v) {
                return $v;
            }
            unset($_SESSION['visitor_id']);
        }
        $token = $_COOKIE[self::COOKIE] ?? null;
        if (is_string($token) && $token !== '') {
            $v = self::fromRememberToken($token);
            if ($v) {
                $_SESSION['visitor_id'] = (int) $v['id'];
                return $v;
            }
        }
        return null;
    }

    public static function signOut(): void
    {
        $token = $_COOKIE[self::COOKIE] ?? null;
        if (is_string($token) && $token !== '') {
            Database::pdo()->prepare('DELETE FROM remember_tokens WHERE token_hash = ?')
                ->execute([hash('sha256', $token)]);
        }
        if (!headers_sent()) {
            setcookie(self::COOKIE, '', ['expires' => time() - 3600, 'path' => '/']);
        }
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    /** Only a hash of the token is stored, so a leaked database cannot be used to log in. */
    public static function createRememberToken(int $visitorId): string
    {
        $pdo = Database::pdo();
        $pdo->prepare('DELETE FROM remember_tokens WHERE expires_at < ?')->execute([now()]);
        $token = bin2hex(random_bytes(32));
        $pdo->prepare('INSERT INTO remember_tokens (visitor_id, token_hash, expires_at) VALUES (?, ?, ?)')
            ->execute([$visitorId, hash('sha256', $token), now(self::REMEMBER_DAYS * 86400)]);
        return $token;
    }

    public static function fromRememberToken(string $token): ?array
    {
        $st = Database::pdo()->prepare(
            'SELECT v.* FROM remember_tokens t JOIN visitors v ON v.id = t.visitor_id
             WHERE t.token_hash = ? AND t.expires_at > ?'
        );
        $st->execute([hash('sha256', $token), now()]);
        return $st->fetch() ?: null;
    }

    private static function setRememberCookie(string $token): void
    {
        if (headers_sent()) {
            return;
        }
        setcookie(self::COOKIE, $token, [
            'expires'  => time() + self::REMEMBER_DAYS * 86400,
            'path'     => '/',
            'httponly' => true,
            'secure'   => !empty($_SERVER['HTTPS']),
            'samesite' => 'Lax',
        ]);
    }

    // ---------- consent and erasure ----------

    public static function recordConsent(int $visitorId): void
    {
        Database::pdo()->prepare(
            'INSERT INTO consents (visitor_id, text_version, ip_hash, agreed_at) VALUES (?, ?, ?, ?)'
        )->execute([$visitorId, CONSENT_VERSION, self::ipHash(), now()]);
    }

    /** Right to erasure: files first, then the row (foreign keys cascade to photos, consents, tokens, queue). */
    public static function deleteAccount(int $visitorId): void
    {
        PhotoService::purgeVisitorFiles($visitorId);
        Database::pdo()->prepare('DELETE FROM visitors WHERE id = ?')->execute([$visitorId]);
    }

    public static function ipHash(): string
    {
        $secret = (string) Env::get('APP_SECRET', 'dev-secret');
        return hash_hmac('sha256', $_SERVER['REMOTE_ADDR'] ?? 'cli', $secret);
    }

    private static function cleanName(string $name): string
    {
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
        return mb_substr($name, 0, 40);
    }

    private static function fail(string $message): array
    {
        return ['ok' => false, 'error' => $message];
    }
}
