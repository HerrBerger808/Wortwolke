<?php
/**
 * Bootstrap – wird von jeder Seite als erstes eingebunden.
 * Lädt Konfiguration, setzt Sicherheits-Header, startet Session, initialisiert DB.
 *
 * Seiten ohne Login/Formular-Token (Teilnehmer-Ansicht, APIs) definieren vorher
 * NO_SESSION – so entstehen keine Session-Dateien pro Aufruf (wichtig für iframes).
 */

if (!defined('APP_ROOT')) {
    define('APP_ROOT', dirname(__DIR__));
}

$configFile = APP_ROOT . '/config.php';
if (!file_exists($configFile)) {
    $script = $_SERVER['SCRIPT_NAME'] ?? '';
    if (!str_ends_with($script, 'install.php')) {
        header('Location: /install.php');
        exit;
    }
} else {
    require_once $configFile;
}

// Fehler nie im Browser anzeigen (außer APP_DEBUG), sondern ins Server-Log schreiben
ini_set('display_errors', (defined('APP_DEBUG') && APP_DEBUG) ? '1' : '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

if (!@date_default_timezone_set(defined('APP_TIMEZONE') ? APP_TIMEZONE : 'Europe/Berlin')) {
    date_default_timezone_set('Europe/Berlin');
}

require_once APP_ROOT . '/includes/db.php';
require_once APP_ROOT . '/includes/helpers.php';
require_once APP_ROOT . '/includes/auth.php';
require_once APP_ROOT . '/includes/WordCloudManager.php';

set_exception_handler(function (\Throwable $e): void {
    error_log('Wortwolke: ' . $e);
    if (!headers_sent()) http_response_code(500);
    if (defined('APP_DEBUG') && APP_DEBUG) {
        echo '<pre>' . htmlspecialchars((string) $e) . '</pre>';
    } elseif (str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/')) {
        if (!headers_sent()) header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => 'Serverfehler – bitte später erneut versuchen.']);
    } else {
        echo '<!DOCTYPE html><html lang="de"><meta charset="UTF-8"><title>Fehler</title>'
           . '<body style="font-family:sans-serif;text-align:center;padding:60px;color:#374151">'
           . '<h2>Es ist ein Fehler aufgetreten.</h2><p>Bitte später erneut versuchen.</p></body></html>';
    }
});

sendSecurityHeaders();

if (!defined('NO_SESSION') && session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => isHttps(),
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_start();
}

// Schema-Migration und Wartung (max. 1× pro Minute) – Zustand liegt in der DB, nicht in der Session
define('SCHEMA_VERSION', 10);
if (DB::isConfigured()) {
    $state = [];
    try {
        $rows = DB::get()->query(
            "SELECT setting_key, setting_value FROM wordcloud_settings
             WHERE setting_key IN ('schema_version', 'maint_last_run')"
        )->fetchAll();
        $state = array_column($rows, 'setting_value', 'setting_key');
    } catch (\Throwable $e) {
        // Tabelle fehlt noch (alte Installation) – Migration unten legt sie an
    }

    // Fehlgeschlagene Migration höchstens 1× pro Minute wiederholen (sonst bei jeder Anfrage)
    $migrateFail = sys_get_temp_dir() . '/wortwolke_migrate_fail_' . md5(APP_ROOT);
    if ((int) ($state['schema_version'] ?? 0) < SCHEMA_VERSION
        && (!is_file($migrateFail) || filemtime($migrateFail) < time() - 60)) {
        try {
            DB::createSchema();
            DB::migrateSchema();
            (new WordCloudManager())->setSetting('schema_version', (string) SCHEMA_VERSION);
            @unlink($migrateFail);
        } catch (\Throwable $e) {
            @touch($migrateFail);
            error_log('Wortwolke: Schema-Migration fehlgeschlagen: ' . $e->getMessage());
        }
    }

    if ((int) ($state['maint_last_run'] ?? 0) < time() - 60) {
        try {
            $mgr = new WordCloudManager();
            $mgr->setSetting('maint_last_run', (string) time());
            $mgr->cleanupExpiredGuestSessions();
            $mgr->cleanupAutoCloseSessions();
            $mgr->purgeOldCounters();
        } catch (\Throwable $e) {
            error_log('Wortwolke: Wartung fehlgeschlagen: ' . $e->getMessage());
        }
        unset($mgr);
    }
    unset($state, $rows, $migrateFail);
}
