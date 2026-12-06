<?php
/**
 * WordCloudManager – Geschäftslogik für Sitzungen und Abstimmungen
 */
class WordCloudManager
{
    const MAX_SYMBOLS     = 20;
    const MAX_SYMBOLS_ABS = 50;
    const DEFAULT_GUEST_MAX_ACTIVE = 20;
    const ARASAAC_API   = 'https://symbole.urff.app/api/v1';
    const MAX_IMAGE_BYTES = 3 * 1024 * 1024;
    const MAX_VOTES_PER_SESSION = 20000;
    const PLACEHOLDER_IMG = 'data:image/svg+xml,%3Csvg xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22 width%3D%2272%22 height%3D%2272%22%3E%3Crect width%3D%2272%22 height%3D%2272%22 fill%3D%22%23dee2e6%22 rx%3D%224%22%2F%3E%3C%2Fsvg%3E';

    private PDO $db;

    const SYMBOL_IMAGE_BASE = 'https://symbole.urff.app/images/';
    const IMAGE_TYPES = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif', 'image/webp' => 'webp'];

    /** Externe BildWort-Bild-URL – nur der echte Bildpfad (kein Query-String, feste Endungen) */
    public static function isRemoteSymbolUrl(string $url): bool
    {
        return strlen($url) <= 255 && (bool) preg_match(
            '#^https://symbole\.urff\.app/images/(?:[A-Za-z0-9_-]+/)?[A-Za-z0-9_-]{8,128}\.(png|jpe?g|gif|webp)\z#', $url);
    }

    public static function isUploadUrl(string $url): bool
    {
        return (bool) preg_match('#^/uploads/img_[a-f0-9_.]+\.(jpg|png|gif|webp)\z#', $url);
    }

    public static function isCachedSymbolUrl(string $url): bool
    {
        return (bool) preg_match('#^/cache/symbols/[a-f0-9]{64}\.(png|jpg|gif|webp)\z#', $url);
    }

    /** Bild-Proxy-URL (/api/symbol.php?f=…) zurück in die externe URL übersetzen; '' wenn keine */
    private static function remoteFromProxyUrl(string $url): string
    {
        return str_starts_with($url, '/api/symbol.php?f=')
            ? self::SYMBOL_IMAGE_BASE . substr($url, strlen('/api/symbol.php?f=')) : '';
    }

    /** Lokale Kopie eines externen Bildes, falls schon im Cache */
    public static function cachedPathFor(string $remoteUrl): ?string
    {
        $hash = hash('sha256', $remoteUrl);
        foreach (self::IMAGE_TYPES as $ext) {
            if (is_file(APP_ROOT . '/public/cache/symbols/' . $hash . '.' . $ext)) {
                return '/cache/symbols/' . $hash . '.' . $ext;
            }
        }
        return null;
    }

    /**
     * URL für den Browser: externe Bilder nie direkt laden (Datenschutz) –
     * stattdessen lokale Kopie oder Bild-Proxy, der das Bild einmalig auf den Server holt.
     */
    public static function publicImageUrl(string $url): string
    {
        if (!self::isRemoteSymbolUrl($url)) return $url;
        return self::cachedPathFor($url) ?? '/api/symbol.php?f=' . substr($url, strlen(self::SYMBOL_IMAGE_BASE));
    }

    /** Geprüfte Bild-URL für die Anzeige im Browser; '' wenn keine gültige */
    public static function displayImageUrl(int $aid, ?string $url): string
    {
        $clean = self::sanitizeImageUrl($aid, (string) $url);
        return $clean === '' ? '' : self::publicImageUrl($clean);
    }

    /** Bild für ein Symbol (für den Browser): vordefiniertes Bild > Bild aus der Stimme > Platzhalter */
    public static function resolveImageUrl(array $predefinedSymbols, int $aid, ?string $voteImageUrl = null): string
    {
        foreach ($predefinedSymbols as $sym) {
            if ((int) ($sym['arasaac_id'] ?? 0) !== $aid) continue;
            $url = self::displayImageUrl($aid, (string) ($sym['image_url'] ?? ''));
            if ($url !== '') return $url;
        }
        return self::displayImageUrl($aid, $voteImageUrl) ?: self::PLACEHOLDER_IMG;
    }

    /** Vom Client gelieferte Bild-URL prüfen und in Speicherform bringen; '' wenn nicht erlaubt */
    public static function sanitizeImageUrl(int $id, string $url): string
    {
        if ($id < 0) return self::isUploadUrl($url) ? $url : '';
        if ($id > 0) {
            if (self::isCachedSymbolUrl($url)) return $url;
            $remote = self::remoteFromProxyUrl($url) ?: $url;
            return self::isRemoteSymbolUrl($remote) ? $remote : '';
        }
        return '';
    }

    public function __construct()
    {
        $this->db = DB::get();
    }

    // =========================================================
    // Einstellungen
    // =========================================================

    /** Pro Anfrage zwischengespeicherte Einstellungen (null = nicht vorhanden) */
    private static array $settingsCache = [];

    public function getSetting(string $key, string $default = ''): string
    {
        if (!array_key_exists($key, self::$settingsCache)) {
            try {
                $stmt = $this->db->prepare(
                    "SELECT setting_value FROM wordcloud_settings WHERE setting_key = :k"
                );
                $stmt->execute([':k' => $key]);
                $row = $stmt->fetch();
                self::$settingsCache[$key] = $row ? (string) $row['setting_value'] : null;
            } catch (\Throwable $e) {
                return $default;
            }
        }
        return self::$settingsCache[$key] ?? $default;
    }

    public function setSetting(string $key, string $value): void
    {
        $this->db->prepare(
            "REPLACE INTO wordcloud_settings (setting_key, setting_value) VALUES (:k, :v)"
        )->execute([':k' => $key, ':v' => $value]);
        self::$settingsCache[$key] = $value;
    }

    public function areResultsVisible(array $session): bool
    {
        $vis = $session['results_visibility'] ?? 'immediate';
        if ($vis === 'immediate') return true;
        if ($vis === 'manual')    return false;
        if ($vis === 'scheduled') {
            $at = $session['results_visible_at'] ?? null;
            return $at !== null && $at <= date('Y-m-d H:i:s');
        }
        return true;
    }

    public function releaseResults(int $id): void
    {
        $this->db->prepare(
            "UPDATE wordcloud_sessions SET results_visibility = 'immediate' WHERE id = :id"
        )->execute([':id' => $id]);
    }

    public function cleanupAutoCloseSessions(): void
    {
        try {
            $now = date('Y-m-d H:i:s');
            $this->db->prepare(
                "UPDATE wordcloud_sessions SET status = 'closed'
                 WHERE status = 'active' AND closes_at IS NOT NULL AND closes_at < :now"
            )->execute([':now' => $now]);
        } catch (\Throwable $e) {}
    }

    // =========================================================
    // Sitzungen
    // =========================================================

    public function createSession(string $title, string $mode, array $symbols, ?int $createdBy = null, string $displayMode = 'cloud', int $maxSymbols = 0, string $resultsVisibility = 'immediate', ?string $resultsVisibleAt = null, ?string $closesAt = null): array
    {
        $symbols     = $this->cacheSymbolImages(array_slice($symbols, 0, self::MAX_SYMBOLS_ABS));
        $code        = $this->generateCode();
        $displayMode = in_array($displayMode, ['cloud','list','umfrage']) ? $displayMode : 'cloud';

        $stmt = $this->db->prepare(
            "INSERT INTO wordcloud_sessions (session_code, title, mode, predefined_symbols, created_by, display_mode, max_symbols, results_visibility, results_visible_at, closes_at, created_at)
             VALUES (:code, :title, :mode, :sym, :uid, :dm, :ms, :rv, :rva, :ca, :now)"
        );
        $stmt->execute([
            ':now'   => date('Y-m-d H:i:s'),
            ':code'  => $code,
            ':title' => $title,
            ':mode'  => $mode,
            ':sym'   => empty($symbols) ? null : json_encode($symbols, JSON_UNESCAPED_UNICODE),
            ':uid'   => $createdBy ?: null,
            ':dm'    => $displayMode,
            ':ms'    => max(0, $maxSymbols),
            ':rv'    => in_array($resultsVisibility, ['immediate','manual','scheduled']) ? $resultsVisibility : 'immediate',
            ':rva'   => $resultsVisibility === 'scheduled' ? $resultsVisibleAt : null,
            ':ca'    => $closesAt,
        ]);

        return ['id' => (int) $this->db->lastInsertId(), 'code' => $code];
    }

    public function createGuestSession(string $title, string $mode, array $symbols, int $hours, string $displayMode = 'cloud', int $maxSymbols = 0, string $resultsVisibility = 'immediate', ?string $resultsVisibleAt = null, ?string $closesAt = null): array
    {
        $symbols     = $this->cacheSymbolImages(array_slice($symbols, 0, self::MAX_SYMBOLS_ABS));
        $code        = $this->generateCode();
        $token       = bin2hex(random_bytes(32));
        $expires     = date('Y-m-d H:i:s', time() + max(1, $hours) * 3600);
        $displayMode = in_array($displayMode, ['cloud','list','umfrage']) ? $displayMode : 'cloud';

        $stmt = $this->db->prepare(
            "INSERT INTO wordcloud_sessions
                (session_code, title, mode, predefined_symbols, is_guest, guest_admin_token, expires_at, display_mode, max_symbols, results_visibility, results_visible_at, closes_at, created_at)
             VALUES (:code, :title, :mode, :sym, 1, :tok, :exp, :dm, :ms, :rv, :rva, :ca, :now)"
        );
        $stmt->execute([
            ':now'   => date('Y-m-d H:i:s'),
            ':code'  => $code,
            ':title' => $title,
            ':mode'  => $mode,
            ':sym'   => empty($symbols) ? null : json_encode($symbols, JSON_UNESCAPED_UNICODE),
            ':tok'   => $token,
            ':exp'   => $expires,
            ':dm'    => $displayMode,
            ':ms'    => max(0, $maxSymbols),
            ':rv'    => in_array($resultsVisibility, ['immediate','manual','scheduled']) ? $resultsVisibility : 'immediate',
            ':rva'   => $resultsVisibility === 'scheduled' ? $resultsVisibleAt : null,
            ':ca'    => $closesAt,
        ]);

        return ['id' => (int) $this->db->lastInsertId(), 'code' => $code, 'token' => $token];
    }

    public function updateGuestSessionSettings(int $id, string $resultsVisibility, ?string $resultsVisibleAt, ?string $closesAt): void
    {
        $stmt = $this->db->prepare(
            "UPDATE wordcloud_sessions
             SET results_visibility = :rv, results_visible_at = :rva, closes_at = :ca
             WHERE id = :id"
        );
        $stmt->execute([
            ':rv'  => in_array($resultsVisibility, ['immediate','manual','scheduled']) ? $resultsVisibility : 'immediate',
            ':rva' => $resultsVisibility === 'scheduled' ? $resultsVisibleAt : null,
            ':ca'  => $closesAt,
            ':id'  => $id,
        ]);
    }

    public function updateSession(int $id, string $title, string $mode, array $symbols, string $displayMode = 'cloud', int $maxSymbols = 0, string $resultsVisibility = 'immediate', ?string $resultsVisibleAt = null, ?string $closesAt = null): bool
    {
        // Vorherige Custom-Images merken, um Waisen zu löschen
        $old       = $this->getSession($id);
        $oldImages = $old ? $this->extractCustomImageUrls($old['predefined_symbols']) : [];

        $symbols     = $this->cacheSymbolImages(array_slice($symbols, 0, self::MAX_SYMBOLS_ABS));
        $displayMode = in_array($displayMode, ['cloud','list','umfrage']) ? $displayMode : 'cloud';
        $stmt        = $this->db->prepare(
            "UPDATE wordcloud_sessions
             SET title = :title, mode = :mode, predefined_symbols = :sym, display_mode = :dm, max_symbols = :ms,
                 results_visibility = :rv, results_visible_at = :rva, closes_at = :ca
             WHERE id = :id"
        );
        $result = $stmt->execute([
            ':title' => $title,
            ':mode'  => $mode,
            ':sym'   => empty($symbols) ? null : json_encode($symbols, JSON_UNESCAPED_UNICODE),
            ':dm'    => $displayMode,
            ':ms'    => max(0, $maxSymbols),
            ':rv'    => in_array($resultsVisibility, ['immediate','manual','scheduled']) ? $resultsVisibility : 'immediate',
            ':rva'   => $resultsVisibility === 'scheduled' ? $resultsVisibleAt : null,
            ':ca'    => $closesAt,
            ':id'    => $id,
        ]);

        // Nicht mehr verwendete Bilder löschen
        $newImages = $this->extractCustomImageUrls($symbols);
        foreach (array_diff($oldImages, $newImages) as $url) {
            if (!$this->isImageUsedInAnySession($url, $id)) {
                $this->deleteImageFile($url);
            }
        }

        return $result;
    }

    /**
     * @param string|null $status    null = alle, 'active', 'closed'
     * @param bool|null   $isGuest   null = alle, true = nur Gast, false = nur Normal
     * @param int|null    $ownerId   null = alle, sonst nur Sitzungen dieses Benutzers
     */
    public function getSessions(?string $status = null, ?bool $isGuest = null, ?int $ownerId = null): array
    {
        $conditions = [];
        $params     = [];

        if ($status !== null) {
            $conditions[]        = 's.status = :status';
            $params[':status']   = $status;
        }
        if ($isGuest !== null) {
            $conditions[]        = 's.is_guest = :is_guest';
            $params[':is_guest'] = $isGuest ? 1 : 0;
        }
        if ($ownerId !== null) {
            $conditions[]        = 's.created_by = :owner';
            $params[':owner']    = $ownerId;
        }

        $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
        // Aggregation in Unterabfrage: kompatibel mit ONLY_FULL_GROUP_BY (MariaDB/MySQL)
        $sql   = "SELECT s.*,
                         COALESCE(v.participant_count, 0) AS participant_count,
                         COALESCE(v.total_votes, 0)       AS total_votes
                  FROM wordcloud_sessions s
                  LEFT JOIN (
                      SELECT session_id,
                             COUNT(DISTINCT participant_token) AS participant_count,
                             COUNT(*)                          AS total_votes
                      FROM wordcloud_votes
                      GROUP BY session_id
                  ) v ON v.session_id = s.id
                  $where
                  ORDER BY s.created_at DESC";

        $stmt = $params ? $this->db->prepare($sql) : $this->db->query($sql);
        if ($params) $stmt->execute($params);

        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $row['predefined_symbols'] = $this->decodeSymbols($row['predefined_symbols']);
        }
        return $rows;
    }

    /** Bestehende (noch nicht abgelaufene) Gastsitzungen – unabhängig vom Status, sonst ließe sich
     *  das Limit durch Schließen und Neuanlegen umgehen */
    public function countActiveGuestSessions(): int
    {
        try {
            $stmt = $this->db->prepare(
                "SELECT COUNT(*) FROM wordcloud_sessions
                 WHERE is_guest = 1 AND (expires_at IS NULL OR expires_at > :now)"
            );
            $stmt->execute([':now' => date('Y-m-d H:i:s')]);
            return (int) $stmt->fetchColumn();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    public function getSession(int $id): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM wordcloud_sessions WHERE id = :id");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        if (!$row) return null;
        $row['predefined_symbols'] = $this->decodeSymbols($row['predefined_symbols']);
        return $row;
    }

    public function getSessionByCode(string $code): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM wordcloud_sessions WHERE session_code = :code"
        );
        $stmt->execute([':code' => strtoupper(trim($code))]);
        $row = $stmt->fetch();
        if (!$row) return null;
        $row['predefined_symbols'] = $this->decodeSymbols($row['predefined_symbols']);
        return $row;
    }

    public function getSessionByGuestToken(string $token): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM wordcloud_sessions WHERE guest_admin_token = :tok AND is_guest = 1"
        );
        $stmt->execute([':tok' => $token]);
        $row = $stmt->fetch();
        if (!$row) return null;
        $row['predefined_symbols'] = $this->decodeSymbols($row['predefined_symbols']);
        return $row;
    }

    public function closeSession(int $id): bool
    {
        return $this->setStatus($id, 'closed');
    }

    /** Wieder öffnen; abgelaufene Schließzeit wird entfernt, sonst schließt die Wartung sofort wieder */
    public function reopenSession(int $id, bool $extendGuestExpiry = false): bool
    {
        $now = date('Y-m-d H:i:s');
        $this->db->prepare(
            "UPDATE wordcloud_sessions SET closes_at = NULL
             WHERE id = :id AND closes_at IS NOT NULL AND closes_at <= :now"
        )->execute([':id' => $id, ':now' => $now]);
        if ($extendGuestExpiry) {
            $hours = max(1, (int) $this->getSetting('guest_session_hours', '24'));
            $this->db->prepare(
                "UPDATE wordcloud_sessions SET expires_at = :exp
                 WHERE id = :id AND is_guest = 1 AND expires_at IS NOT NULL AND expires_at <= :now"
            )->execute([':exp' => date('Y-m-d H:i:s', time() + $hours * 3600), ':id' => $id, ':now' => $now]);
        }
        return $this->setStatus($id, 'active');
    }

    public function deleteSession(int $id): bool
    {
        $session     = $this->getSession($id);
        $customImages = $session ? $this->extractCustomImageUrls($session['predefined_symbols']) : [];

        $stmt   = $this->db->prepare("DELETE FROM wordcloud_sessions WHERE id = :id");
        $result = $stmt->execute([':id' => $id]);

        // Bilder löschen, die nirgends mehr verwendet werden
        foreach ($customImages as $url) {
            if (!$this->isImageUsedInAnySession($url, 0)) {
                $this->deleteImageFile($url);
            }
        }

        return $result;
    }

    public function resetVotes(int $id): bool
    {
        $stmt = $this->db->prepare("DELETE FROM wordcloud_votes WHERE session_id = :id");
        return $stmt->execute([':id' => $id]);
    }

    /** Alte Login-/Ratenzähler und Fehlschlag-Merker entfernen */
    public function purgeOldCounters(): void
    {
        $this->db->prepare("DELETE FROM wordcloud_login_attempts WHERE last_at < :old")
            ->execute([':old' => time() - 86400]);
        $this->purgeMissMarkers();
    }

    /** Abgelaufene Gastsitzungen schließen und nach Aufbewahrungsfrist löschen */
    public function cleanupExpiredGuestSessions(): void
    {
        try {
            $now = date('Y-m-d H:i:s');

            // 1. Abgelaufene aktive Sitzungen schließen
            $this->db->prepare(
                "UPDATE wordcloud_sessions SET status = 'closed'
                 WHERE is_guest = 1 AND status = 'active' AND expires_at < :now"
            )->execute([':now' => $now]);

            // 2. Sitzungen nach Ablauf der Aufbewahrungsfrist löschen
            $retHours = max(0, (int) $this->getSetting('guest_retention_hours', '0'));
            $cutoff   = $retHours > 0
                ? date('Y-m-d H:i:s', time() - $retHours * 3600)
                : $now;

            $stmt = $this->db->prepare(
                "SELECT id FROM wordcloud_sessions
                 WHERE is_guest = 1 AND expires_at < :cutoff"
            );
            $stmt->execute([':cutoff' => $cutoff]);
            foreach ($stmt->fetchAll() as $row) {
                $this->deleteSession((int) $row['id']);
            }
        } catch (\Throwable $e) {}
    }

    // =========================================================
    // Abstimmung
    // =========================================================

    /** Sitzung nimmt Stimmen an (Status aktiv, Schließzeit/Gast-Ablauf nicht überschritten) */
    public static function isSessionOpen(array $session): bool
    {
        $now = date('Y-m-d H:i:s');
        if (($session['status'] ?? '') !== 'active') return false;
        if (!empty($session['closes_at']) && $session['closes_at'] <= $now) return false;
        return !self::isGuestExpired($session);
    }

    public static function isGuestExpired(array $session): bool
    {
        return !empty($session['is_guest']) && !empty($session['expires_at'])
            && $session['expires_at'] <= date('Y-m-d H:i:s');
    }

    public function toggleVote(string $code, string $token, int $arasaacId): array
    {
        // SQLite: Schreibsperre vorab holen (BEGIN IMMEDIATE). Sonst kann ein Lesen-dann-Schreiben
        // unter gleichzeitigen Stimmen sofort mit "database is locked" scheitern, ohne zu warten.
        if (DB::getType() !== 'sqlite') return $this->toggleVoteInner($code, $token, $arasaacId);
        $this->db->exec('BEGIN IMMEDIATE');
        try {
            $result = $this->toggleVoteInner($code, $token, $arasaacId);
            $this->db->exec('COMMIT');
            return $result;
        } catch (\Throwable $e) {
            try { $this->db->exec('ROLLBACK'); } catch (\Throwable $ignored) {}
            throw $e;
        }
    }

    private function toggleVoteInner(string $code, string $token, int $arasaacId): array
    {
        $stmt = $this->db->prepare(
            "SELECT id, status, mode, max_symbols, predefined_symbols, closes_at, is_guest, expires_at
             FROM wordcloud_sessions WHERE session_code = :code"
        );
        $stmt->execute([':code' => strtoupper($code)]);
        $session = $stmt->fetch();
        $stmt->closeCursor();

        if (!$session) {
            return ['success' => false, 'voted' => false, 'error' => 'Sitzung nicht gefunden'];
        }
        if (!self::isSessionOpen($session)) {
            return ['success' => false, 'voted' => false, 'error' => 'Sitzung ist geschlossen'];
        }
        $sessionId = (int) $session['id'];

        // Eigene Stimme zurückziehen ist immer möglich
        $del = $this->db->prepare(
            "DELETE FROM wordcloud_votes
             WHERE session_id = :sid AND participant_token = :tok AND arasaac_id = :aid"
        );
        $del->execute([':sid' => $sessionId, ':tok' => $token, ':aid' => $arasaacId]);
        if ($del->rowCount() > 0) {
            return ['success' => true, 'voted' => false];
        }

        // Neue Stimme: Beschriftung und Bild nie vom Client übernehmen
        $symbol = null;
        foreach ($this->decodeSymbols($session['predefined_symbols']) as $sym) {
            if ((int) ($sym['arasaac_id'] ?? 0) === $arasaacId) {
                $symbol = ['label' => (string) $sym['label'], 'image_url' => (string) ($sym['image_url'] ?? '')];
                break;
            }
        }
        if (!$symbol && $session['mode'] !== 'symbols' && $arasaacId > 0) {
            $symbol = $this->getCachedSymbol($arasaacId);
        }
        if (!$symbol) {
            return ['success' => false, 'voted' => false, 'error' => 'Symbol nicht verfügbar'];
        }

        $total = $this->db->prepare("SELECT COUNT(*) FROM wordcloud_votes WHERE session_id = :sid");
        $total->execute([':sid' => $sessionId]);
        if ((int) $total->fetchColumn() >= self::MAX_VOTES_PER_SESSION) {
            return ['success' => false, 'voted' => false, 'error' => 'Maximale Stimmenzahl dieser Sitzung erreicht'];
        }

        $maxVotes = (int) ($session['max_symbols'] ?? 0);
        if ($maxVotes > 0) {
            $cnt = $this->db->prepare(
                "SELECT COUNT(*) FROM wordcloud_votes WHERE session_id = :sid AND participant_token = :tok"
            );
            $cnt->execute([':sid' => $sessionId, ':tok' => $token]);
            if ((int) $cnt->fetchColumn() >= $maxVotes) {
                return ['success' => false, 'voted' => false,
                        'error' => 'Limit: maximal ' . $maxVotes . ' Auswahl' . ($maxVotes !== 1 ? 'en' : '')];
            }
        }

        try {
            $this->db->prepare(
                "INSERT INTO wordcloud_votes (session_id, participant_token, arasaac_id, label, image_url, voted_at)
                 VALUES (:sid, :tok, :aid, :label, :img, :at)"
            )->execute([
                ':sid'   => $sessionId,
                ':tok'   => $token,
                ':aid'   => $arasaacId,
                ':label' => mb_substr($symbol['label'], 0, 80),
                ':img'   => self::sanitizeImageUrl($arasaacId, $symbol['image_url']) ?: null,
                ':at'    => date('Y-m-d H:i:s'),
            ]);
        } catch (\PDOException $e) {
            // Unique constraint: paralleler Klick hat die Stimme bereits angelegt
            if (str_starts_with((string) $e->getCode(), '23')) {
                return ['success' => true, 'voted' => true];
            }
            throw $e;
        }

        if (!empty($session['is_guest']) && $this->getSetting('guest_expiry_mode', 'creation') === 'activity') {
            $hours = max(1, (int) $this->getSetting('guest_session_hours', '24'));
            $this->db->prepare("UPDATE wordcloud_sessions SET expires_at = :exp WHERE id = :id")
                ->execute([':exp' => date('Y-m-d H:i:s', time() + $hours * 3600), ':id' => $sessionId]);
        }
        return ['success' => true, 'voted' => true];
    }

    /** Symbol aus dem Suchergebnis-Cache (gefüllt durch searchArasaac) */
    private function getCachedSymbol(int $arasaacId): ?array
    {
        try {
            $stmt = $this->db->prepare("SELECT label, image_url FROM wordcloud_symbols WHERE arasaac_id = :id");
            $stmt->execute([':id' => $arasaacId]);
            $row = $stmt->fetch();
            return $row ? ['label' => (string) $row['label'], 'image_url' => (string) $row['image_url']] : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Ergebnis pro Symbol. Bei vordefinierten Symbolen gelten immer die aktuelle
     * Beschriftung und das aktuelle Bild der Sitzung.
     */
    public function getCloudData(int $sessionId, array $predefinedSymbols = []): array
    {
        $stmt = $this->db->prepare(
            "SELECT arasaac_id, MAX(label) AS label, COUNT(*) AS vote_count, MAX(image_url) AS image_url
             FROM wordcloud_votes
             WHERE session_id = :sid
             GROUP BY arasaac_id"
        );
        $stmt->execute([':sid' => $sessionId]);
        $rows = $stmt->fetchAll();

        $presetLabels = [];
        foreach ($predefinedSymbols as $sym) {
            $presetLabels[(int) ($sym['arasaac_id'] ?? 0)] = (string) ($sym['label'] ?? '');
        }
        foreach ($rows as &$row) {
            $aid = (int) $row['arasaac_id'];
            $row['arasaac_id'] = $aid;
            $row['vote_count'] = (int) $row['vote_count'];
            if (($presetLabels[$aid] ?? '') !== '') $row['label'] = $presetLabels[$aid];
            $row['image_url'] = self::resolveImageUrl($predefinedSymbols, $aid, $row['image_url']);
        }
        unset($row);
        usort($rows, fn($x, $y) => [$y['vote_count'], $x['label']] <=> [$x['vote_count'], $y['label']]);
        return $rows;
    }

    /** Eigene Stimmen eines Teilnehmers mit Beschriftung und Bild (für die Anzeige „Deine Auswahl“) */
    public function getParticipantVoteItems(int $sessionId, string $token, array $predefinedSymbols = []): array
    {
        $stmt = $this->db->prepare(
            "SELECT arasaac_id, label, image_url FROM wordcloud_votes
             WHERE session_id = :sid AND participant_token = :tok ORDER BY id"
        );
        $stmt->execute([':sid' => $sessionId, ':tok' => $token]);
        $presetLabels = [];
        foreach ($predefinedSymbols as $sym) {
            $presetLabels[(int) ($sym['arasaac_id'] ?? 0)] = (string) ($sym['label'] ?? '');
        }
        return array_map(function (array $row) use ($presetLabels, $predefinedSymbols) {
            $aid = (int) $row['arasaac_id'];
            return [
                'arasaac_id' => $aid,
                'label'      => ($presetLabels[$aid] ?? '') !== '' ? $presetLabels[$aid] : (string) $row['label'],
                'image_url'  => self::resolveImageUrl($predefinedSymbols, $aid, $row['image_url']),
            ];
        }, $stmt->fetchAll());
    }

    public function getParticipantVotes(int $sessionId, string $token): array
    {
        $stmt = $this->db->prepare(
            "SELECT arasaac_id FROM wordcloud_votes
             WHERE session_id = :sid AND participant_token = :tok"
        );
        $stmt->execute([':sid' => $sessionId, ':tok' => $token]);
        return array_map('intval', array_column($stmt->fetchAll(), 'arasaac_id'));
    }

    public function activeParticipants(int $sessionId): int
    {
        $stmt = $this->db->prepare(
            "SELECT COUNT(DISTINCT participant_token) AS n
             FROM wordcloud_votes
             WHERE session_id = :sid AND voted_at >= :since"
        );
        $stmt->execute([':sid' => $sessionId, ':since' => date('Y-m-d H:i:s', time() - 300)]);
        return (int) $stmt->fetchColumn();
    }

    public function deleteUploadedImage(string $imageUrl, int $excludeSessionId = 0): bool
    {
        if (!preg_match('#^/uploads/img_[a-f0-9_.]+\.(jpg|png|gif|webp)$#', $imageUrl)) return false;
        if ($this->isImageUsedInAnySession($imageUrl, $excludeSessionId)) return false;
        $this->deleteImageFile($imageUrl);
        return true;
    }

    // =========================================================
    // ARASAAC-API
    // =========================================================

    public function searchArasaac(string $query, string $lang = 'de'): array
    {
        $url = self::ARASAAC_API . '/search?q=' . rawurlencode($query) . '&limit=30&images=origin';

        $raw = $this->httpGet($url);
        if ($raw === null) return [];

        $data = json_decode($raw, true);
        if (!is_array($data) || empty($data['items'])) return [];

        $results = [];
        foreach ($data['items'] as $item) {
            $stringId = (string) ($item['id'] ?? '');
            if ($stringId === '') continue;

            $imageUrl = (string) ($item['imageUrl'] ?? '');
            if (!self::isRemoteSymbolUrl($imageUrl)) continue;

            // API returns string IDs – derive a stable numeric ID within MySQL INT range
            $numericId = (abs(crc32($stringId)) & 0x7FFFFFFF) ?: 1;

            // Build keywords from dedicated array or fall back to label/description
            $keywords = [];
            if (!empty($item['keywords']) && is_array($item['keywords'])) {
                $keywords = array_values(array_filter(
                    $item['keywords'],
                    fn($k) => is_string($k) && $k !== ''
                ));
            }
            if (empty($keywords) && is_string($item['label'] ?? null) && $item['label'] !== '')             $keywords[] = $item['label'];
            if (empty($keywords) && is_string($item['description'] ?? null) && $item['description'] !== '') $keywords[] = $item['description'];
            if (empty($keywords)) continue;

            $results[] = [
                'id'        => $numericId,
                'keywords'  => array_slice($keywords, 0, 8),
                'image_url' => $imageUrl,
            ];
        }

        // Treffer merken: Stimmen für gesuchte Symbole übernehmen Beschriftung/Bild nur von hier
        try {
            $this->db->beginTransaction();
            $up = $this->db->prepare(
                "REPLACE INTO wordcloud_symbols (arasaac_id, label, image_url, updated_at) VALUES (:id, :l, :u, :t)"
            );
            foreach ($results as $r) {
                $up->execute([':id' => $r['id'], ':l' => mb_substr($r['keywords'][0], 0, 80), ':u' => $r['image_url'], ':t' => time()]);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            error_log('Wortwolke: Symbol-Cache: ' . $e->getMessage());
        }
        // Vorschaubilder parallel vorladen; der Browser bekommt nur gleiche-Herkunft-URLs
        $this->prefetchRemoteImages(array_column($results, 'image_url'));
        foreach ($results as &$r) $r['image_url'] = self::publicImageUrl($r['image_url']);
        unset($r);
        return $results;
    }

    /** Bilder vordefinierter Symbole lokal speichern (max. ~15 s pro Speichervorgang, Rest lädt der Bild-Proxy später) */
    public function cacheSymbolImages(array $symbols): array
    {
        $deadline = microtime(true) + 15;
        foreach ($symbols as &$sym) {
            $url = self::sanitizeImageUrl((int) ($sym['arasaac_id'] ?? 0), (string) ($sym['image_url'] ?? ''));
            if ($url === '') {
                unset($sym['image_url']);
                continue;
            }
            $sym['image_url'] = $url;
            if (self::isRemoteSymbolUrl($url)) {
                $local = self::cachedPathFor($url) ?? (microtime(true) < $deadline ? $this->cacheRemoteImage($url) : null);
                if ($local !== null) $sym['image_url'] = $local;
            }
        }
        unset($sym);
        return $symbols;
    }

    /** Externes Symbolbild einmalig herunterladen und lokal ablegen; lokale URL oder null */
    public function cacheRemoteImage(string $url): ?string
    {
        if (!self::isRemoteSymbolUrl($url)) return null;
        if ($cached = self::cachedPathFor($url)) return $cached;
        if (self::recentMiss($url)) return null;
        return $this->storeImage($url, $this->httpGet($url, self::MAX_IMAGE_BYTES, 5));
    }

    /**
     * Mehrere Bilder parallel vorladen (z.B. Vorschaubilder einer Suche), Zeitbudget gesamt.
     * So muss der Browser danach nur noch statische Dateien laden statt vieler Proxy-Aufrufe.
     */
    public function prefetchRemoteImages(array $urls, float $budgetSeconds = 3.0): void
    {
        if (!function_exists('curl_multi_init')) return;
        $todo = array_values(array_filter(array_unique($urls), fn($u) =>
            self::isRemoteSymbolUrl($u) && self::cachedPathFor($u) === null && !self::recentMiss($u)));
        if (!$todo) return;

        $mh = curl_multi_init();
        if (defined('CURLMOPT_MAX_HOST_CONNECTIONS')) curl_multi_setopt($mh, CURLMOPT_MAX_HOST_CONNECTIONS, 6);
        $handles = [];
        foreach ($todo as $url) {
            $ch = curl_init($url);
            curl_setopt_array($ch, self::curlOptions(self::MAX_IMAGE_BYTES, (int) ceil($budgetSeconds)));
            curl_multi_add_handle($mh, $ch);
            $handles[$url] = $ch;
        }
        $deadline = microtime(true) + $budgetSeconds;
        do {
            $status = curl_multi_exec($mh, $running);
            if ($running) curl_multi_select($mh, 0.2);
        } while ($running && $status === CURLM_OK && microtime(true) < $deadline);

        foreach ($handles as $url => $ch) {
            $data = curl_multi_getcontent($ch);
            $ok   = curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200 && is_string($data) && strlen($data) <= self::MAX_IMAGE_BYTES;
            $this->storeImage($url, $ok ? $data : null);
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }
        curl_multi_close($mh);
    }

    /** Heruntergeladene Bilddaten prüfen (Typ anhand des Inhalts) und speichern; bei Fehlschlag merken */
    private function storeImage(string $url, ?string $data): ?string
    {
        $dir = APP_ROOT . '/public/cache/symbols';
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        $hash = hash('sha256', $url);
        $mime = $data !== null ? (new \finfo(FILEINFO_MIME_TYPE))->buffer($data) : '';
        if ($data === null || strlen($data) < 100 || !isset(self::IMAGE_TYPES[$mime])
            || @getimagesizefromstring($data) === false) {
            @touch($dir . '/.' . $hash . '.miss');
            return null;
        }
        $file = $hash . '.' . self::IMAGE_TYPES[$mime];
        if (@file_put_contents($dir . '/' . $file, $data, LOCK_EX) === false) return null;
        @unlink($dir . '/.' . $hash . '.miss');
        return '/cache/symbols/' . $file;
    }

    /** Download kürzlich fehlgeschlagen (10 Minuten Pause) */
    private static function recentMiss(string $url): bool
    {
        $miss = APP_ROOT . '/public/cache/symbols/.' . hash('sha256', $url) . '.miss';
        return is_file($miss) && filemtime($miss) > time() - 600;
    }

    /** Bild ist der Anwendung bekannt (Suchergebnis-Cache oder vordefiniertes Symbol einer Sitzung)? */
    public function isKnownSymbolImage(string $url): bool
    {
        try {
            $stmt = $this->db->prepare("SELECT 1 FROM wordcloud_symbols WHERE image_url = :u LIMIT 1");
            $stmt->execute([':u' => $url]);
            if ($stmt->fetchColumn()) return true;
            // Ältere Sitzungen: Dateiname im gespeicherten JSON der vordefinierten Symbole
            $stmt = $this->db->prepare("SELECT 1 FROM wordcloud_sessions WHERE predefined_symbols LIKE :p LIMIT 1");
            $stmt->execute([':p' => '%' . basename($url) . '%']);
            return (bool) $stmt->fetchColumn();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Alte Fehlschlag-Merker im Bild-Cache entfernen */
    public function purgeMissMarkers(): void
    {
        foreach (glob(APP_ROOT . '/public/cache/symbols/.*.miss') ?: [] as $file) {
            if (filemtime($file) < time() - 600) @unlink($file);
        }
    }

    /** cURL-Optionen: nur HTTPS, keine Weiterleitungen, Zeit- und Größenlimit */
    private static function curlOptions(int $maxBytes, int $timeout): array
    {
        return [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_USERAGENT      => 'Wortwolke/1.0',
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_MAXFILESIZE    => $maxBytes,
            CURLOPT_NOPROGRESS     => false,
            // Abbruch, sobald mehr als $maxBytes ankommen (auch ohne Content-Length).
            // CURLOPT_XFERINFOFUNCTION gibt es erst ab PHP 8.2 – sonst CURLOPT_PROGRESSFUNCTION (gleiche ersten Parameter)
            (defined('CURLOPT_XFERINFOFUNCTION') ? CURLOPT_XFERINFOFUNCTION : CURLOPT_PROGRESSFUNCTION)
                                   => fn($ch, $dlTotal, $dlNow) => $dlNow > $maxBytes ? 1 : 0,
        ];
    }

    /** HTTPS-GET ohne Weiterleitungen, mit Zeit- und Größenlimit */
    private function httpGet(string $url, int $maxBytes = 1048576, int $timeout = 8): ?string
    {
        if (!str_starts_with($url, 'https://')) return null;

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, self::curlOptions($maxBytes, $timeout));
            $raw  = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            return ($raw !== false && $code === 200 && strlen($raw) <= $maxBytes) ? $raw : null;
        }

        if (ini_get('allow_url_fopen')) {
            $ctx = stream_context_create([
                'http' => [
                    'timeout'         => $timeout,
                    'ignore_errors'   => true,
                    'follow_location' => 0,
                    'header'          => "User-Agent: Wortwolke/1.0\r\n",
                ],
            ]);
            $raw = @file_get_contents($url, false, $ctx, 0, $maxBytes + 1);
            $status = $http_response_header[0] ?? '';
            return ($raw !== false && strlen($raw) <= $maxBytes && preg_match('#^HTTP/\S+ 200#', $status)) ? $raw : null;
        }

        return null;
    }

    // =========================================================
    // Bild-Cleanup
    // =========================================================

    private function extractCustomImageUrls(array $symbols): array
    {
        $urls = [];
        foreach ($symbols as $sym) {
            // Nur eigene Uploads gehören zu einer Sitzung; /cache/symbols/ ist ein gemeinsamer Cache
            $url = (string) ($sym['image_url'] ?? '');
            if (self::isUploadUrl($url)) {
                $urls[] = $url;
            }
        }
        return $urls;
    }

    private function isImageUsedInAnySession(string $imageUrl, int $excludeId): bool
    {
        // Auch Stimmen zählen: die Wolke zeigt das Bild, solange es Stimmen dafür gibt
        $votes = $this->db->prepare("SELECT 1 FROM wordcloud_votes WHERE image_url = :u LIMIT 1");
        $votes->execute([':u' => $imageUrl]);
        if ($votes->fetchColumn()) return true;

        $sql  = $excludeId
            ? "SELECT predefined_symbols FROM wordcloud_sessions WHERE id != :eid AND predefined_symbols IS NOT NULL"
            : "SELECT predefined_symbols FROM wordcloud_sessions WHERE predefined_symbols IS NOT NULL";
        $stmt = $excludeId
            ? $this->db->prepare($sql)
            : $this->db->query($sql);
        if ($excludeId) $stmt->execute([':eid' => $excludeId]);

        foreach ($stmt->fetchAll() as $row) {
            foreach ($this->decodeSymbols($row['predefined_symbols']) as $sym) {
                if (($sym['image_url'] ?? '') === $imageUrl) return true;
            }
        }
        return false;
    }

    private function deleteImageFile(string $imageUrl): void
    {
        if (!self::isUploadUrl($imageUrl) && !self::isCachedSymbolUrl($imageUrl)) return;
        $path = defined('APP_ROOT') ? APP_ROOT . '/public' . $imageUrl : '';
        if ($path && file_exists($path)) @unlink($path);
    }

    // =========================================================
    // Hilfsmethoden
    // =========================================================

    private function setStatus(int $id, string $status): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE wordcloud_sessions SET status = :s WHERE id = :id"
        );
        return $stmt->execute([':s' => $status, ':id' => $id]);
    }

    private function decodeSymbols(?string $json): array
    {
        if (!$json) return [];
        return json_decode($json, true) ?? [];
    }

    private function generateCode(): string
    {
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= $chars[random_int(0, strlen($chars) - 1)];
            }
            $stmt = $this->db->prepare(
                "SELECT id FROM wordcloud_sessions WHERE session_code = :c"
            );
            $stmt->execute([':c' => $code]);
        } while ($stmt->fetch());
        return $code;
    }

    public static function isValidToken(string $token): bool
    {
        return (bool) preg_match('/^[a-f0-9\-]{32,64}$/i', $token);
    }
}
