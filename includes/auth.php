<?php
/**
 * Admin-Authentifizierung – DB-basiert mit config.php-Fallback
 */
class Auth
{
    private const SESSION_KEY     = 'wc_admin';
    private const CSRF_KEY        = 'wc_csrf';
    private const TIMEOUT_SECONDS = 7200;
    private const MAX_FAILS       = 5;
    private const LOCK_SECONDS    = 900;
    // Gültiger bcrypt-Hash ohne bekanntes Passwort – gleicht Antwortzeit für unbekannte Benutzer an
    private const DUMMY_HASH      = '$2y$12$9u6OaJlvW5yTiKlqkQ3V9eEj1QpDh9qLwv8lZ9Gk0kQ0bq7xWc8yG';

    public static function check(): bool
    {
        if (empty($_SESSION[self::SESSION_KEY])) return false;
        if (!empty($_SESSION['wc_login_time']) &&
            time() - $_SESSION['wc_login_time'] > self::TIMEOUT_SECONDS) {
            self::logout();
            return false;
        }
        // Gelöschte oder herabgestufte Benutzer sofort berücksichtigen
        $uid = (int) ($_SESSION['wc_user_id'] ?? 0);
        if ($uid > 0) {
            try {
                $stmt = DB::get()->prepare("SELECT is_admin FROM wordcloud_users WHERE id = :id");
                $stmt->execute([':id' => $uid]);
                $row = $stmt->fetch();
                if (!$row) {
                    self::logout();
                    return false;
                }
                $_SESSION['wc_is_admin'] = (bool) $row['is_admin'];
            } catch (\Throwable $e) {}
        }
        return true;
    }

    public static function require(): void
    {
        if (!self::check()) {
            $target = urlencode($_SERVER['REQUEST_URI'] ?? '/admin/');
            header('Location: /admin/login.php?redirect=' . $target);
            exit;
        }
    }

    public static function requireAdmin(): void
    {
        self::require();
        if (!self::isAdmin()) {
            http_response_code(403);
            die('Kein Zugriff.');
        }
    }

    public static function isAdmin(): bool
    {
        return !empty($_SESSION['wc_is_admin']);
    }

    /** Admins dürfen alles; Lehrkräfte nur eigene, nicht-Gast-Sitzungen */
    public static function canManageSession(array $session): bool
    {
        if (self::isAdmin()) return true;
        return empty($session['is_guest'])
            && (int) ($session['created_by'] ?? 0) === self::currentUserId()
            && self::currentUserId() > 0;
    }

    public static function currentUsername(): string
    {
        return $_SESSION['wc_username'] ?? '';
    }

    public static function currentUserId(): int
    {
        return (int) ($_SESSION['wc_user_id'] ?? 0);
    }

    public static function login(string $username, string $password): bool
    {
        $username = trim($username);
        if ($username === '' || $password === '') return false;

        $user = null;
        try {
            $pdo  = DB::get();
            $stmt = $pdo->prepare(
                "SELECT id, password_hash, is_admin FROM wordcloud_users WHERE username = :u LIMIT 1"
            );
            $stmt->execute([':u' => $username]);
            $user = $stmt->fetch() ?: null;
            if ($user && password_verify($password, $user['password_hash'])) {
                self::clearFailures($username);
                self::startSession($username, (int) $user['id'], (bool) $user['is_admin']);
                return true;
            }
        } catch (\Throwable $e) {
            // Tabelle noch nicht vorhanden – Fallback unten
        }

        // Fallback auf ADMIN_HASH in config.php – nur solange kein DB-Benutzer "admin" existiert,
        // sonst bliebe das Installations-Passwort nach einer Passwortänderung gültig
        $useFallback = $username === 'admin' && !$user && defined('ADMIN_HASH');
        if (!$user && !$useFallback) {
            password_verify($password, self::DUMMY_HASH);
        }
        if ($useFallback && password_verify($password, ADMIN_HASH)) {
            self::clearFailures($username);
            self::startSession('admin', 0, true);
            return true;
        }

        self::recordFailure($username);
        return false;
    }

    private static function attemptKey(string $username): string
    {
        return hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . mb_strtolower(trim($username)));
    }

    public static function isLockedOut(string $username): bool
    {
        try {
            $stmt = DB::get()->prepare("SELECT fails, last_at FROM wordcloud_login_attempts WHERE ip_hash = :h");
            $stmt->execute([':h' => self::attemptKey($username)]);
            $row = $stmt->fetch();
            return $row && (int) $row['fails'] >= self::MAX_FAILS
                && time() - (int) $row['last_at'] < self::LOCK_SECONDS;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private static function recordFailure(string $username): void
    {
        try {
            $pdo  = DB::get();
            $key  = self::attemptKey($username);
            $now  = time();
            $stmt = $pdo->prepare("SELECT fails, last_at FROM wordcloud_login_attempts WHERE ip_hash = :h");
            $stmt->execute([':h' => $key]);
            $row   = $stmt->fetch();
            $fails = ($row && $now - (int) $row['last_at'] < self::LOCK_SECONDS) ? (int) $row['fails'] + 1 : 1;
            $pdo->prepare("REPLACE INTO wordcloud_login_attempts (ip_hash, fails, last_at) VALUES (:h, :f, :t)")
                ->execute([':h' => $key, ':f' => $fails, ':t' => $now]);
            $pdo->prepare("DELETE FROM wordcloud_login_attempts WHERE last_at < :old")
                ->execute([':old' => $now - 86400]);
        } catch (\Throwable $e) {}
    }

    private static function clearFailures(string $username): void
    {
        try {
            DB::get()->prepare("DELETE FROM wordcloud_login_attempts WHERE ip_hash = :h")
                ->execute([':h' => self::attemptKey($username)]);
        } catch (\Throwable $e) {}
    }

    private static function startSession(string $username, int $userId, bool $isAdmin): void
    {
        session_regenerate_id(true);
        $_SESSION[self::SESSION_KEY]  = true;
        $_SESSION['wc_login_time']    = time();
        $_SESSION['wc_username']      = $username;
        $_SESSION['wc_user_id']       = $userId;
        $_SESSION['wc_is_admin']      = $isAdmin;
        $_SESSION[self::CSRF_KEY]     = bin2hex(random_bytes(32));
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            setcookie(session_name(), '', time() - 3600, '/');
        }
        session_destroy();
    }

    public static function csrfInput(): string
    {
        return '<input type="hidden" name="csrf_token" value="'
             . htmlspecialchars(self::getCsrfToken()) . '">';
    }

    public static function getCsrfToken(): string
    {
        if (empty($_SESSION[self::CSRF_KEY])) {
            $_SESSION[self::CSRF_KEY] = bin2hex(random_bytes(32));
        }
        return $_SESSION[self::CSRF_KEY];
    }

    public static function requireCsrf(): void
    {
        $token    = $_POST['csrf_token'] ?? '';
        $expected = $_SESSION[self::CSRF_KEY] ?? '';
        if (!$token || !hash_equals($expected, $token)) {
            http_response_code(403);
            die('Ungültiger CSRF-Token.');
        }
    }
}
