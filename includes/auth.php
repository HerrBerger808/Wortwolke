<?php
/**
 * Admin-Authentifizierung – DB-basiert mit config.php-Fallback
 */
class Auth
{
    private const SESSION_KEY     = 'wc_admin';
    private const CSRF_KEY        = 'wc_csrf';
    private const TIMEOUT_SECONDS = 7200;
    private const LOCK_SECONDS    = 900;
    private const MAX_FAILS_IP_USER = 5;   // pro Client-Netz und Benutzer
    private const MAX_FAILS_USER    = 20;  // pro Benutzer über alle Netze (verteilte Angriffe)
    private const MAX_FAILS_IP      = 100; // pro Client-Netz über alle Benutzer (großzügig: geteilte Schulnetze)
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
        // Gelöschte/herabgestufte Benutzer und geänderte Passwörter sofort berücksichtigen
        try {
            $uid = (int) ($_SESSION['wc_user_id'] ?? 0);
            if ($uid > 0) {
                $stmt = DB::get()->prepare("SELECT is_admin, password_hash FROM wordcloud_users WHERE id = :id");
                $stmt->execute([':id' => $uid]);
                $row = $stmt->fetch();
                if (!$row || !hash_equals((string) ($_SESSION['wc_pw_fp'] ?? ''), self::fingerprint($row['password_hash']))) {
                    self::logout();
                    return false;
                }
                $_SESSION['wc_is_admin'] = (bool) $row['is_admin'];
            } else {
                // Notfall-Admin aus config.php: ungültig, sobald ein DB-Benutzer "admin" existiert
                $stmt = DB::get()->prepare("SELECT COUNT(*) FROM wordcloud_users WHERE username = 'admin'");
                $stmt->execute();
                $fp = defined('ADMIN_HASH') ? self::fingerprint(ADMIN_HASH) : '';
                if ((int) $stmt->fetchColumn() > 0 || !hash_equals((string) ($_SESSION['wc_pw_fp'] ?? ''), $fp)) {
                    self::logout();
                    return false;
                }
            }
        } catch (\Throwable $e) {}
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

    /**
     * Anmeldung versuchen: 'ok', 'locked' oder 'invalid'.
     * Jeder Versuch wird VOR der Passwortprüfung atomar gezählt (keine Umgehung durch parallele Anfragen).
     */
    public static function attemptLogin(string $username, string $password): string
    {
        $username = trim($username);
        $canon    = strtolower($username);
        $net      = clientNet();
        $keys     = [
            'ipuser' => [counterKey('login|ipuser|' . $net . '|' . $canon), self::MAX_FAILS_IP_USER],
            'user'   => [counterKey('login|user|' . $canon),                self::MAX_FAILS_USER],
            'ip'     => [counterKey('login|ip|' . $net),                     self::MAX_FAILS_IP],
        ];

        try {
            $locked = false;
            foreach ($keys as [$key, $max]) {
                if (bumpCounter($key, self::LOCK_SECONDS) > $max) $locked = true;
            }
            if ($locked) return 'locked';
        } catch (\Throwable $e) {
            // Zähler nicht verfügbar (Tabelle fehlt) – Anmeldung trotzdem prüfen
        }

        // Nur das Format erlauben, mit dem Benutzer angelegt werden (verhindert Schreibvarianten
        // wie "ádmin", die unter MySQL-Kollationen auf denselben Benutzer passen würden)
        $formatOk = (bool) preg_match('/^[A-Za-z0-9_]{2,32}$/D', $username)
                 && $password !== '' && strlen($password) <= 1024 && !str_contains($password, "\0");

        $user = null;
        if ($formatOk) {
            try {
                $stmt = DB::get()->prepare(
                    "SELECT id, username, password_hash, is_admin FROM wordcloud_users WHERE username = :u LIMIT 1"
                );
                $stmt->execute([':u' => $username]);
                $user = $stmt->fetch() ?: null;
                $stmt->closeCursor();
            } catch (\Throwable $e) {
                // Tabelle noch nicht vorhanden – Fallback unten
            }
        }

        $ok = false;
        if ($user) {
            $ok = password_verify($password, $user['password_hash']);
            if ($ok) self::startSession($user['username'], (int) $user['id'], (bool) $user['is_admin'], $user['password_hash']);
        } elseif ($formatOk && $username === 'admin' && defined('ADMIN_HASH')) {
            // Notfall-Login aus config.php – nur solange kein DB-Benutzer "admin" existiert
            $ok = password_verify($password, ADMIN_HASH);
            if ($ok) self::startSession('admin', 0, true, ADMIN_HASH);
        } else {
            password_verify($formatOk ? $password : 'x', self::DUMMY_HASH);
        }

        if ($ok) {
            try {
                $pdo = DB::get();
                $del = $pdo->prepare("DELETE FROM wordcloud_login_attempts WHERE ip_hash = :k");
                $del->execute([':k' => $keys['ipuser'][0]]);
                $del->execute([':k' => $keys['user'][0]]);
                // Erfolgreiche Anmeldungen verbrauchen kein Kontingent des (evtl. geteilten) Schulnetzes
                $pdo->prepare("UPDATE wordcloud_login_attempts SET fails = fails - 1 WHERE ip_hash = :k AND fails > 0")
                    ->execute([':k' => $keys['ip'][0]]);
            } catch (\Throwable $e) {}
            return 'ok';
        }
        return 'invalid';
    }

    /** Nach Änderung des eigenen Passworts angemeldet bleiben (andere Sitzungen enden trotzdem) */
    public static function refreshFingerprint(string $passwordHash): void
    {
        $_SESSION['wc_pw_fp'] = self::fingerprint($passwordHash);
    }

    private static function fingerprint(string $passwordHash): string
    {
        return hash_hmac('sha256', $passwordHash, appSecret());
    }

    private static function startSession(string $username, int $userId, bool $isAdmin, string $passwordHash): void
    {
        session_regenerate_id(true);
        $_SESSION[self::SESSION_KEY]  = true;
        $_SESSION['wc_login_time']    = time();
        $_SESSION['wc_username']      = $username;
        $_SESSION['wc_user_id']       = $userId;
        $_SESSION['wc_is_admin']      = $isAdmin;
        $_SESSION['wc_pw_fp']         = self::fingerprint($passwordHash);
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
        $token    = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';
        $expected = (string) ($_SESSION[self::CSRF_KEY] ?? '');
        if ($token === '' || $expected === '' || !hash_equals($expected, $token)) {
            http_response_code(403);
            die('Ungültiger CSRF-Token.');
        }
    }
}
