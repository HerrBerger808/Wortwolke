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

/**
 * Einfache Ratenbegrenzung pro IP (Zähler je Zeitfenster in wordcloud_login_attempts).
 * true = Limit überschritten. Bei DB-Problemen wird nicht blockiert.
 */
function rateLimitExceeded(string $bucket, int $max, int $windowSeconds): bool
{
    try {
        $pdo  = DB::get();
        $key  = hash('sha256', 'rl|' . $bucket . '|' . ($_SERVER['REMOTE_ADDR'] ?? ''));
        $now  = time();
        $stmt = $pdo->prepare("SELECT fails, last_at FROM wordcloud_login_attempts WHERE ip_hash = :k");
        $stmt->execute([':k' => $key]);
        $row = $stmt->fetch();
        if ($row && $now - (int) $row['last_at'] < $windowSeconds) {
            if ((int) $row['fails'] >= $max) return true;
            $pdo->prepare("UPDATE wordcloud_login_attempts SET fails = fails + 1 WHERE ip_hash = :k")
                ->execute([':k' => $key]);
        } else {
            $pdo->prepare("REPLACE INTO wordcloud_login_attempts (ip_hash, fails, last_at) VALUES (:k, 1, :t)")
                ->execute([':k' => $key, ':t' => $now]);
        }
    } catch (\Throwable $e) {}
    return false;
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
         . "script-src 'self' 'unsafe-inline'; font-src 'self'; img-src 'self' data: blob: https://symbole.urff.app; "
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
