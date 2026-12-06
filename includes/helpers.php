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
