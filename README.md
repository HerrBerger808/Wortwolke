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

- PHP ≥ 8.0 mit `pdo_mysql` **oder** `pdo_sqlite` sowie `curl`, `gd`, `fileinfo`, `mbstring`
- MariaDB / MySQL ≥ 10.3 **oder** SQLite (kein separater Server nötig)
- Apache mit `mod_rewrite` und `mod_headers` (für nginx siehe unten)
- Ausgehender HTTPS-Zugriff auf `symbole.urff.app` (Symbolsuche und Bild-Cache)

Alle Bibliotheken (Bootstrap, Bootstrap Icons, QR-Code, html2canvas) liegen lokal unter `public/assets/` –
es werden keine externen CDNs geladen, die IP-Adressen der Teilnehmenden gehen nicht an Dritte.

---

## Installation

### Option A – SQLite (empfohlen für einfache Setups)

Kein separater Datenbankserver nötig – ideal für kleine Schulinstallationen.

```bash
git clone <repo-url> /var/www/html/wortwolke
chown -R www-data:www-data /var/www/html/wortwolke
```

Dann `https://ihre-domain.de/install.php` aufrufen und **SQLite** wählen.  
Der Assistent legt die Datenbankdatei automatisch unter `data/wordcloud.sqlite` an.

### Option B – MySQL / MariaDB

```bash
git clone <repo-url> /var/www/html/wortwolke
chown -R www-data:www-data /var/www/html/wortwolke
```

Datenbankbenutzer anlegen:
```sql
CREATE USER 'wordcloud_user'@'localhost' IDENTIFIED BY 'sicheres_passwort';
GRANT ALL ON wordcloud.* TO 'wordcloud_user'@'localhost';
FLUSH PRIVILEGES;
```

Dann `https://ihre-domain.de/install.php` aufrufen und **MySQL/MariaDB** wählen.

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

```apache
<VirtualHost *:80>
    ServerName wortwolke.schule.de
    DocumentRoot /var/www/html/wortwolke/public

    <Directory /var/www/html/wortwolke/public>
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

### nginx

`.htaccess`-Dateien werden von nginx ignoriert. Die wichtigsten Regeln müssen dort manuell gesetzt werden:

```nginx
root /var/www/html/wortwolke/public;

# Keine Skriptausführung in Upload- und Cache-Verzeichnis
location ~* ^/(uploads|cache)/.*\.(php\d?|phtml|phar|html?|svg)$ { deny all; }
# Interne Partials nicht direkt aufrufbar
location ~ /(\.|_) { deny all; }
```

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
    │   └── remove_upload.php# Bild entfernen
    ├── assets/
    │   ├── css/             # Eigene Stile, Bootstrap Icons + Webfonts
    │   └── vendor/          # Bootstrap, qrcode-generator, html2canvas (lokal, kein CDN)
    ├── uploads/             # Hochgeladene Bilder (von www-data schreibbar, keine Skriptausführung)
    └── cache/symbols/       # Lokal gecachte Piktogramme (automatisch befüllt, keine Skriptausführung)
```

---

## Sicherheitshinweise

- Passwörter: bcrypt (cost 12, automatisch gesaltet), Verarbeitung nur über `password_hash` / `password_verify`
- Login: Sperre nach 5 Fehlversuchen pro IP und Benutzername für 15 Minuten; gelöschte oder herabgestufte Konten verlieren sofort ihre Rechte
- Rollen: Lehrkräfte sehen und verwalten nur eigene Sitzungen; Einstellungen und Benutzerverwaltung nur für Admins
- CSRF-Schutz auf allen Formularen, Sitzungs-Cookies `HttpOnly` + `SameSite=Strict`
- Bilder: Externe Symbolbilder nur von `https://symbole.urff.app` (strikte Allowlist, keine Weiterleitungen); beim Caching wird der Dateityp anhand des Inhalts bestimmt. Uploads werden per GD neu kodiert
- In `uploads/` und `cache/` ist die Ausführung von Skripten per `.htaccess` gesperrt
- Abstimmung: Im Modus „Nur Symbole" werden nur vorgegebene Symbole akzeptiert; Beschriftung und Bild kommen immer aus der Sitzung
- CSV-Export ist gegen Formel-Injection geschützt
- Content Security Policy: Skripte, Styles und Schriften nur vom eigenen Server, Bilder zusätzlich von `symbole.urff.app`
- Der `DocumentRoot` zeigt auf `public/` – `config.php` und die SQLite-Datei sind nicht über HTTP erreichbar
- Empfehlung: HTTPS mit HSTS am Webserver aktivieren und in den Einstellungen ein Limit für aktive Gastsitzungen setzen

---

## Lizenz

Piktogramme von [BildWort](https://symbole.urff.app) stehen unter der
[Creative Commons BY 4.0](https://creativecommons.org/licenses/by/4.0/) Lizenz.
