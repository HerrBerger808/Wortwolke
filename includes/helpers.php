<?php
/**
 * Hilfsfunktionen
 */

/** HTML-Sonderzeichen escapen */
function e(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** DB-Datetime ('Y-m-d H:i:s') → HTML datetime-local value ('Y-m-dTH:i') */
function datetimeLocalVal(?string $dbDatetime): string
{
    if (!$dbDatetime) return '';
    return substr(str_replace(' ', 'T', $dbDatetime), 0, 16);
}

/** Stunden als "X Tage Y Stunden" ausgeben */
function fmtHours(int $hours): string
{
    if ($hours <= 0) return '0 Stunden';
    $d = intdiv($hours, 24);
    $h = $hours % 24;
    $parts = [];
    if ($d > 0) $parts[] = $d . ' Tag' . ($d !== 1 ? 'e' : '');
    if ($h > 0) $parts[] = $h . ' Stunde' . ($h !== 1 ? 'n' : '');
    return implode(' ', $parts);
}

/** POST-Wert trimmen */
function post(string $key, string $default = ''): string
{
    return is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : $default;
}

/** GET-Wert trimmen */
function get(string $key, string $default = ''): string
{
    return is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : $default;
}

/** Flash-Nachricht setzen */
function setFlash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

/** Flash-Nachrichten als Bootstrap-Alerts ausgeben */
function renderFlash(): string
{
    if (empty($_SESSION['flash'])) return '';
    $html = '';
    foreach ($_SESSION['flash'] as $f) {
        $html .= '<div class="alert alert-' . e($f['type']) . ' alert-dismissible shadow-sm">'
               . $f['message']
               . '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
    }
    unset($_SESSION['flash']);
    return $html;
}

/** Datum formatieren */
function fmtDate(string $dt): string
{
    return $dt ? date('d.m.Y', strtotime($dt)) : '–';
}

function fmtDateTime(string $dt): string
{
    return $dt ? date('d.m.Y H:i', strtotime($dt)) : '–';
}

/** App-Titel (mit Fallback) */
function appTitle(): string
{
    return defined('APP_TITLE') ? APP_TITLE : 'Wortwolke';
}

/** Impressum-Link (leer wenn keine URL konfiguriert) */
function impressumLink(string $style = 'color:#9ca3af;font-size:11px;text-decoration:none;'): string
{
    try {
        $url = (new WordCloudManager())->getSetting('impressum_url', '');
    } catch (\Throwable $e) {
        return '';
    }
    if (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $url)) return '';
    return '<a href="' . htmlspecialchars($url) . '" target="_blank" rel="noopener noreferrer"'
         . ($style ? ' style="' . htmlspecialchars($style) . '"' : '') . '>Impressum</a>';
}

function isHttps(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

/** Basis-URL für Links/QR-Codes: APP_URL aus config.php, sonst aus der Anfrage (Host geprüft) */
function appBaseUrl(): string
{
    if (defined('APP_URL') && preg_match('#^https?://[^\s"\'<>]+$#i', APP_URL)) {
        return rtrim(APP_URL, '/');
    }
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    if (!preg_match('/^[A-Za-z0-9.\-]+(:\d{1,5})?$/', $host)) {
        $host = (string) ($_SERVER['SERVER_NAME'] ?? 'localhost');
    }
    return (isHttps() ? 'https://' : 'http://') . $host;
}

/** Text aus Formularen: Steuerzeichen entfernen, trimmen, kürzen */
function clampText(string $s, int $max): string
{
    $s = preg_replace('/\p{Cc}+/u', ' ', $s) ?? '';
    return mb_substr(trim($s), 0, $max);
}

/** Geheimer Schlüssel für Pseudonymisierung (APP_SECRET oder aus config.php abgeleitet) */
function appSecret(): string
{
    static $secret = null;
    if ($secret === null) {
        $material = defined('APP_SECRET') ? APP_SECRET
            : (defined('ADMIN_HASH') ? ADMIN_HASH : '') . (defined('DB_PASS') ? DB_PASS : '') . (defined('DB_PATH') ? DB_PATH : '');
        $secret = hash('sha256', 'wortwolke|' . $material . '|' . APP_ROOT, true);
    }
    return $secret;
}

/** Client-Netz: IPv4-Adresse bzw. IPv6-/64-Präfix (verhindert Umgehung durch wechselnde IPv6-Adressen) */
function clientNet(): string
{
    $ip  = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    $bin = @inet_pton($ip);
    if ($bin === false) return $ip;
    if (strlen($bin) === 16) {
        if (str_starts_with($bin, str_repeat("\0", 10) . "\xff\xff")) return inet_ntop(substr($bin, 12));
        return bin2hex(substr($bin, 0, 8)) . '::/64';
    }
    return $ip;
}

/** Zähler-Schlüssel: HMAC statt Klartext/einfachem Hash (IP-Adressen nicht rückrechenbar) */
function counterKey(string $data): string
{
    return hash_hmac('sha256', $data, appSecret());
}

/**
 * Zähler atomar erhöhen und neuen Stand liefern (festes Zeitfenster ab dem ersten Ereignis).
 * Atomar per UPSERT – parallele Anfragen können das Limit nicht umgehen.
 */
function bumpCounter(string $key, int $windowSeconds): int
{
    $pdo = DB::get();
    $now = time();
    $sql = DB::getType() === 'sqlite'
        ? "INSERT INTO wordcloud_login_attempts (ip_hash, fails, last_at) VALUES (:k, 1, :now)
           ON CONFLICT(ip_hash) DO UPDATE SET
               fails   = CASE WHEN last_at < :old  THEN 1    ELSE fails + 1 END,
               last_at = CASE WHEN last_at < :old2 THEN :now2 ELSE last_at END"
        : "INSERT INTO wordcloud_login_attempts (ip_hash, fails, last_at) VALUES (:k, 1, :now)
           ON DUPLICATE KEY UPDATE
               fails   = IF(last_at < :old,  1,     fails + 1),
               last_at = IF(last_at < :old2, :now2, last_at)";
    $pdo->prepare($sql)->execute([
        ':k' => $key, ':now' => $now, ':old' => $now - $windowSeconds,
        ':old2' => $now - $windowSeconds, ':now2' => $now,
    ]);
    $stmt = $pdo->prepare("SELECT fails FROM wordcloud_login_attempts WHERE ip_hash = :k");
    $stmt->execute([':k' => $key]);
    return (int) $stmt->fetchColumn();
}

/** Ratenbegrenzung pro Client-Netz. true = Limit überschritten. Bei DB-Problemen wird nicht blockiert. */
function rateLimitExceeded(string $bucket, int $max, int $windowSeconds): bool
{
    try {
        return bumpCounter(counterKey('rl|' . $bucket . '|' . clientNet()), $windowSeconds) > $max;
    } catch (\Throwable $e) {
        return false;
    }
}

/** Passwortregeln (bcrypt: max. 72 Byte, keine Nullbytes); null = in Ordnung */
function passwordError(string $password): ?string
{
    if (strlen($password) < 8)            return 'Passwort muss mindestens 8 Zeichen haben.';
    if (strlen($password) > 72)           return 'Passwort darf höchstens 72 Byte lang sein.';
    if (str_contains($password, "\0"))    return 'Passwort enthält ungültige Zeichen.';
    return null;
}

/** true, wenn der Webserver-DocumentRoot nicht auf public/ zeigt (dann wären z.B. data/ und .git erreichbar) */
function documentRootMismatch(): bool
{
    $docRoot = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
    $public  = realpath(APP_ROOT . '/public');
    return $docRoot !== false && $public !== false && $docRoot !== $public;
}

/** Pfad lexikalisch normalisieren ("." und ".." auflösen), ohne dass er existieren muss */
function normalizePath(string $path): string
{
    $parts = [];
    foreach (explode('/', str_replace('\\', '/', $path)) as $part) {
        if ($part === '' || $part === '.') continue;
        if ($part === '..') { array_pop($parts); continue; }
        $parts[] = $part;
    }
    return '/' . implode('/', $parts);
}

/** Sicherheits-Header für alle PHP-Seiten (unabhängig von Apache mod_headers / nginx) */
function sendSecurityHeaders(): void
{
    if (headers_sent()) return;
    $script     = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
    $embeddable = (bool) preg_match('#(^|/)(join|results)\.php$#', $script) && !str_contains($script, '/admin/');

    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; "
         . "script-src 'self' 'unsafe-inline'; font-src 'self'; img-src 'self' data: blob:; "
         . "connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'"
         . ($embeddable ? '' : "; frame-ancestors 'self'"));
    if (!$embeddable) header('X-Frame-Options: SAMEORIGIN');
    if (isHttps()) header('Strict-Transport-Security: max-age=31536000');
}

/** JSON-Response ausgeben und beenden */
function jsonResponse(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
