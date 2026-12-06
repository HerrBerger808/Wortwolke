# Wortwolke

Kollaboratives Wortwolken-Tool mit Piktogrammen aus der [BildWort-API](https://symbole.urff.app) für den schulischen Einsatz.

Teilnehmer stimmen über Symbole ab, die Wolke wächst live im Browser – kein Account, kein App-Download.

---

## Features

**Abstimmung**
- Drei Eingabe-Modi: *Nur Symbole* (Vorgabe), *Nur Suche* (freie Symbolsuche), *Beides*
- Eigene Bilder hochladen (JPG, PNG, GIF, WEBP) als Alternative zu Piktogrammen
- Nochmaliges Klicken zieht die Stimme zurück (Toggle)
- Optionales Limit: max. N Symbole pro Teilnehmer
- „Deine Auswahl“: eigene Stimmen bleiben sichtbar und zurückziehbar, auch wenn die Ergebnisse noch verborgen sind

**Ergebnis-Darstellung** (einstellbar pro Sitzung)
- **Wolke** – Spiralförmig, Größe nach Stimmenzahl
- **Reihe** – Von groß nach klein nebeneinander
- **Umfrage** – Rangliste mit Platz und Stimmenzahl je Zeile

**Ergebnis-Sichtbarkeit**
- *Sofort* – Ergebnis ab dem ersten Klick sichtbar
- *Nach Freigabe* – Admin gibt manuell frei
- *Ab Datum* – Automatische Freigabe zu einem festgelegten Zeitpunkt

**Sitzungsverwaltung**
- Gastsitzungen – Lehrer erstellen eigene Sitzungen ohne Admin-Login über `/guest.php`
- Automatisches Schließen der Abstimmung zu einem einstellbaren Zeitpunkt
- Stimmen zurücksetzen ohne Sitzung zu löschen
- Ergebnisse exportieren (CSV)

**Einbettung (iFrame)**

Jede Sitzung kann über drei verschiedene Links eingebettet werden:

| Typ | URL | Beschreibung |
|-----|-----|--------------|
| Nur Abgabe | `/join.php?code=XXXX&embed=1&hidecloud=1` | Nur die Abstimmungs-Schaltflächen, keine Wolke |
| Nur Ergebnis | `/results.php?code=XXXX&embed=1` | Nur die Ergebnis-Wolke, kein Abstimmungsbereich |
| Abgabe → Ergebnis | `/join.php?code=XXXX&embed=1` | Abstimmung und Wolke kombiniert |

Die Embed-Codes werden im Admin-Bereich und in der Gastadmin-Ansicht als fertige `<iframe>`-Snippets angezeigt.

**Weitere Features**
- Vorlesefunktion (Web Speech API, kein Server nötig)
- Lokales Bild-Caching – externe Piktogramme werden beim ersten Aufruf lokal gespeichert
- Kollaborativ – Wolke aktualisiert sich automatisch alle 3 Sekunden für alle Teilnehmer
- Vollständig anonym – kein Account, Stimmen werden per Browser-Token verfolgt
- Passwörter mit bcrypt (cost 12) gehashed und gesaltet

---

## Voraussetzungen

- PHP ≥ 8.1 mit `pdo_mysql` **oder** `pdo_sqlite` sowie `curl`, `gd`, `fileinfo`, `mbstring`
- MariaDB / MySQL ≥ 10.3 **oder** SQLite (kein separater Server nötig)
- Apache mit `AllowOverride All` für `public/` (für nginx siehe unten)
- Ausgehender HTTPS-Zugriff des **Servers** auf `symbole.urff.app` (Symbolsuche und Bild-Cache)

Alle Bibliotheken (Bootstrap, Bootstrap Icons, QR-Code, html2canvas) liegen lokal unter `public/assets/`.
Auch die Symbolbilder liefert der eigene Server aus (Bild-Proxy mit lokalem Cache) – die Browser der
Teilnehmenden laden nichts von Dritt-Servern, ihre IP-Adressen gehen nicht an Dritte.

---

## Installation

### Option A – SQLite (empfohlen für einfache Setups)

Kein separater Datenbankserver nötig – ideal für kleine Schulinstallationen.

```bash
git clone <repo-url> /var/www/wortwolke
cd /var/www/wortwolke
# Der Webserver darf nur in diese Verzeichnisse schreiben:
chown www-data data public/uploads public/cache public/cache/symbols
# Nur für die Installation (config.php und install.lock werden angelegt):
chown www-data .
```

Dann `https://ihre-domain.de/install.php` aufrufen und **SQLite** wählen.  
Der Assistent legt die Datenbankdatei automatisch unter `data/wordcloud.sqlite` an.
Anschließend das Schreibrecht im Programmverzeichnis wieder entziehen (siehe Checkliste unten).

### Option B – MySQL / MariaDB

```bash
git clone <repo-url> /var/www/wortwolke
cd /var/www/wortwolke
chown www-data public/uploads public/cache public/cache/symbols
chown www-data .   # nur für die Installation
```

Datenbankbenutzer anlegen:
```sql
CREATE USER 'wordcloud_user'@'localhost' IDENTIFIED BY 'sicheres_passwort';
GRANT ALL ON wordcloud.* TO 'wordcloud_user'@'localhost';
FLUSH PRIVILEGES;
```

Dann `https://ihre-domain.de/install.php` aufrufen und **MySQL/MariaDB** wählen.

Nach erfolgreicher Installation ist der Assistent über `install.lock` gesperrt – auch wenn
`config.php` später fehlt. Für eine Neuinstallation `install.lock` und `config.php` löschen.

### Konfiguration per Hand (optional)

Statt dem Assistenten kann `config.example.php` kopiert und angepasst werden:

```bash
cp config.example.php config.php
```

Admin-Passwort-Hash erzeugen:
```bash
php -r "echo password_hash('meinPasswort', PASSWORD_BCRYPT, ['cost'=>12]);"
```

### Apache-Konfiguration

> **Wichtig:** Der `DocumentRoot` muss auf den Unterordner `public/` zeigen,
> damit `includes/`, `config.php` und die SQLite-Datei nicht über das Web erreichbar sind.
> Das Programm **nicht** unter `/var/www/html/` ablegen: Die Standard-Seite von Apache liefert diesen Ordner
> aus und ignoriert dort `.htaccess`-Dateien – Datenbank und `.git` wären dann per IP-Adresse abrufbar.
> Die Standard-Seite am besten deaktivieren: `a2dissite 000-default && systemctl reload apache2`.

```apache
<VirtualHost *:443>
    ServerName wortwolke.schule.de
    DocumentRoot /var/www/wortwolke/public

    <Directory /var/www/wortwolke/public>
        AllowOverride All
        Require all granted
    </Directory>

    SSLEngine on
    # SSLCertificateFile / SSLCertificateKeyFile, z.B. von Let's Encrypt (certbot)
</VirtualHost>
```

Sicherheits-Header (Content-Security-Policy, X-Frame-Options, HSTS bei HTTPS …) setzt die
Anwendung selbst – sie greifen daher auch ohne `mod_headers` und unter nginx.

### nginx

`.htaccess`-Dateien werden von nginx ignoriert. Die wichtigsten Regeln müssen dort manuell gesetzt werden:

```nginx
root /var/www/wortwolke/public;

# Keine Skriptausführung in Upload- und Cache-Verzeichnis
location ~* ^/(uploads|cache)/.*\.(php\d?|phtml|phar|html?|svg)$ { deny all; }
# Interne Partials und versteckte Dateien nicht direkt aufrufbar
location ~ /(\.|_) { deny all; }
location ~* \.(sqlite3?|db|log|bak|sql|lock)$ { deny all; }
```

---

## Produktivbetrieb – Checkliste

- [ ] `DocumentRoot` zeigt auf `public/`, das Programm liegt **nicht** unter `/var/www/html/` (Admin-Übersicht und
  Installer warnen, wenn der DocumentRoot falsch ist). Prüfen – alle Aufrufe müssen 403 oder 404 liefern:
  `curl -I http://<server-ip>/wortwolke/data/wordcloud.sqlite` und `curl -I http://<server-ip>/wortwolke/.git/config`
- [ ] HTTPS aktiv; in `config.php` `APP_URL` setzen (feste Adresse für Links und QR-Codes)
- [ ] `APP_TIMEZONE` stimmt (Standard `Europe/Berlin`) – wichtig für Schließzeiten und Ablauf
- [ ] `APP_DEBUG` ist **nicht** gesetzt (Fehler landen nur im Server-Log, Besucher sehen eine neutrale Fehlerseite)
- [ ] Nach der Installation Rechte zurücksetzen:
  `chown root:www-data . config.php && chmod 640 config.php` – der Webserver schreibt dann nur noch
  in `data/`, `public/uploads/` und `public/cache/symbols/`
- [ ] `install.lock` ist vorhanden (Installations-Assistent gesperrt)
- [ ] Eigene Admin-Konten in der Benutzerverwaltung anlegen. Sobald ein Datenbank-Benutzer `admin`
  existiert, gilt das Installations-Passwort aus `config.php` nicht mehr
- [ ] Gastsitzungen: Limit gleichzeitig aktiver Sitzungen (Standard **20**), Ablaufzeit und
  Aufbewahrungsfrist unter *Einstellungen* prüfen
- [ ] Backups: `data/wordcloud.sqlite` (bzw. `mysqldump`) und `public/uploads/`
- [ ] Updates per `git pull` – Datenbank-Änderungen werden beim nächsten Aufruf automatisch übernommen
  (nach diesem Update müssen sich angemeldete Admins/Lehrkräfte einmal neu anmelden, und Teilnehmerseiten,
  die während des Updates geöffnet sind, einmal neu geladen werden – am besten außerhalb der Unterrichtszeit aktualisieren)
- [ ] Access-Logs: Gast-Admin-Links enthalten ihr Zugangstoken in der URL – Logs entsprechend schützen
  bzw. mit `%U` statt `%r` (ohne Query-String) protokollieren

---

## Verwendung

### Für Admins

1. `/admin/` aufrufen und anmelden
2. **Neue Sitzung** erstellen – Titel, Modus und ggf. Symbole festlegen
3. Den 6-stelligen Code (z.B. `K4MN7R`) an Teilnehmer weitergeben oder direkt den Link teilen
4. Sitzung bei Bedarf schließen, Stimmen zurücksetzen oder Ergebnisse freigeben

### Für Lehrer ohne Admin-Account

`/guest.php` aufrufen → Gastsitzung erstellen → Gastadmin-Link speichern.  
Über den Gastadmin-Link können Sitzung verwaltet und Embed-Codes abgerufen werden.

### Für Teilnehmer

`/` aufrufen, Code eingeben oder den direkten Link `/join.php?code=XXXX` öffnen.

---

## URLs im Überblick

| URL | Beschreibung |
|-----|--------------|
| `/` | Startseite – Code eingeben |
| `/join.php?code=XXXX` | Teilnehmer-Abstimmungsansicht |
| `/results.php?code=XXXX` | Ergebnis-Ansicht (nur Wolke) |
| `/guest.php` | Gastsitzung erstellen |
| `/guest-admin.php?token=…` | Gastsitzung verwalten |
| `/admin/` | Admin-Übersicht |
| `/admin/login.php` | Admin-Anmeldung |
| `/install.php` | Installations-Assistent (einmalig) |

---

## Dateistruktur

```
/
├── config.php              # Konfiguration (nicht eingecheckt, nicht im Web!)
├── config.example.php      # Vorlage für config.php
├── includes/               # PHP-Klassen (außerhalb public/ – nicht im Web)
│   ├── bootstrap.php       # Initialisierung, Session, Helpers
│   ├── db.php              # Datenbankverbindung (MySQL & SQLite)
│   ├── auth.php            # Authentifizierung (bcrypt, CSRF)
│   ├── WordCloudManager.php# Gesamte Geschäftslogik
│   └── helpers.php         # Hilfsfunktionen
└── public/                 # ← DocumentRoot
    ├── .htaccess            # Sicherheits-Header, CSP, Rewrite
    ├── index.php            # Startseite (Code-Eingabe)
    ├── join.php             # Teilnehmer-Abstimmungsansicht
    ├── results.php          # Ergebnis-Ansicht (einbettbar)
    ├── guest.php            # Gastsitzung erstellen
    ├── guest-admin.php      # Gastsitzung verwalten
    ├── install.php          # Installations-Assistent
    ├── admin/
    │   ├── index.php        # Sitzungs-Übersicht
    │   ├── login.php        # Anmeldung
    │   ├── logout.php       # Abmeldung
    │   ├── create.php       # Neue Sitzung
    │   ├── edit.php         # Sitzung bearbeiten
    │   ├── action.php       # Schließen / Öffnen / Löschen / Reset
    │   ├── export.php       # CSV-Export
    │   ├── votes.php        # Stimmen-Übersicht
    │   ├── guests.php       # Gastsitzungen-Übersicht
    │   ├── users.php        # Benutzerverwaltung
    │   └── settings.php     # Einstellungen
    ├── api/
    │   ├── search.php       # BildWort-Suchproxy
    │   ├── vote.php         # Stimme abgeben / zurückziehen
    │   ├── data.php         # Live-Daten (Polling)
    │   ├── upload.php       # Bild-Upload
    │   ├── remove_upload.php# Bild entfernen
    │   └── symbol.php       # Bild-Proxy für Symbolbilder (lokaler Cache, Datenschutz)
    ├── assets/
    │   ├── css/             # Eigene Stile (cloud.css: Ergebnis-Darstellung), Bootstrap Icons + Webfonts
    │   ├── js/cloud.js      # Gemeinsame Darstellung Wolke/Reihe/Umfrage (join.php, results.php)
    │   └── vendor/          # Bootstrap, qrcode-generator, html2canvas (lokal, kein CDN)
    ├── uploads/             # Hochgeladene Bilder (von www-data schreibbar, keine Skriptausführung)
    └── cache/symbols/       # Lokal gecachte Piktogramme (automatisch befüllt, keine Skriptausführung)
```

---

## Sicherheitshinweise

- Passwörter: bcrypt (cost 12, automatisch gesaltet), Verarbeitung nur über `password_hash` / `password_verify`
- Login: max. 5 Fehlversuche pro Netz und Benutzer, 20 pro Benutzer insgesamt und 100 pro Netz in 15 Minuten
  (atomar gezählt, IPv6 pro /64-Netz, Zähler pseudonymisiert per HMAC). Gelöschte oder herabgestufte Konten
  und geänderte Passwörter beenden bestehende Anmeldungen sofort
- Rollen: Lehrkräfte sehen und verwalten nur eigene Sitzungen; Einstellungen und Benutzerverwaltung nur für Admins
- CSRF-Schutz auf allen Formularen, Sitzungs-Cookies `HttpOnly` + `SameSite=Strict` (+ `Secure` bei HTTPS), Strict-Mode gegen Session-Fixation
- Teilnehmende bekommen keine Cookies; die Teilnehmer-APIs funktionieren nur mit dem Sitzungscode (kein Durchzählen von IDs)
- Bilder: Symbolbilder lädt nur der Server – ausschließlich echte Bildpfade von `https://symbole.urff.app/images/`
  (keine Weiterleitungen, Größen- und Zeitlimit, Dateityp anhand des Inhalts) – und liefert sie aus dem lokalen
  Cache bzw. über den Bild-Proxy `/api/symbol.php` aus. Uploads werden per GD neu kodiert (max. 25 Megapixel)
- In `uploads/` und `cache/` ist die Ausführung von Skripten per `.htaccess` gesperrt
- Abstimmung: Beschriftung und Bild bestimmt immer der Server – bei vorgegebenen Symbolen aus der Sitzung, bei gesuchten Symbolen
  aus dem serverseitigen Suchergebnis-Cache. Eigene Texte lassen sich so nicht in die Wolke schmuggeln. Nach Schließzeit oder
  Ablauf werden keine Stimmen mehr angenommen
- CSV-Export ist gegen Formel-Injection geschützt
- Content Security Policy: Skripte, Styles, Schriften und Bilder nur vom eigenen Server;
  Einbetten per iframe nur für `join.php` und `results.php` erlaubt
- Installer: nach der Installation gesperrt (`install.lock`), `config.php` und SQLite-Datei mit Rechten `640`,
  SQLite-Pfad muss absolut sein und außerhalb von `public/` liegen
- Gastsitzungen: standardmäßig max. 20 gleichzeitig bestehende (nicht abgelaufene) Sitzungen,
  max. 10 neue pro Stunde und Netz; Suche, Abstimmung und Bild-Proxy sind ebenfalls ratenbegrenzt
- Teilnehmer-Token werden im Header statt in der URL übertragen (nicht in Server-Logs)
- Der `DocumentRoot` zeigt auf `public/`; `includes/` und `data/` sind zusätzlich per `.htaccess` gesperrt

---

## Lizenz

Piktogramme von [BildWort](https://symbole.urff.app) stehen unter der
[Creative Commons BY 4.0](https://creativecommons.org/licenses/by/4.0/) Lizenz.
