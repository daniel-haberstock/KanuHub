# Composer-Workflow für die Kanuhub Vereins-App

## Wofür wird Composer hier gebraucht?

Die App nutzt eine PHP-Library für **Web-Push-Benachrichtigungen**:
`minishlink/web-push` (samt Abhängigkeiten: guzzle, web-token/jwt-library etc.)

Diese Library wird mit Composer installiert und liegt in `app/public/lib/vendor/`.

---

## Wann muss etwas erneuert werden?

### A) Niemals — wenn alles läuft

Composer ist **kein Laufzeit-Tool**. Auf Strato läuft nur PHP — der `vendor/`-Ordner
liegt dort als statisches Verzeichnis. Solange:
- die App keine neuen PHP-Libraries braucht,
- die Push-Library keine kritischen Sicherheitsupdates hat,
- die PHP-Version auf Strato stabil bleibt,

**muss man nichts tun**.

### B) Sicherheitsupdates (1–2× pro Jahr empfehlenswert)

Composer-Update lokal ausführen, vendor neu hochladen:

```powershell
cd "<projekt>\app\lib"
$env:OPENSSL_CONF = "C:\xampp\apache\conf\openssl.cnf"
& "C:\xampp\php\php.exe" composer.phar update
```

Dann das ganze `vendor/`-Verzeichnis per FTP nach Strato hochladen
(ca. 5–6 MB, ca. 1.300 Dateien).

### C) Neue Library hinzufügen

1. `app/public/lib/composer.json` öffnen, im `require`-Block ergänzen:
   ```json
   "minishlink/web-push": "^9.0",
   "neue-library/name": "^1.0"
   ```
2. Lokal installieren:
   ```powershell
   & "C:\xampp\php\php.exe" composer.phar install
   ```
3. `vendor/` per FTP hoch.

### D) PHP-Version auf Strato wechselt

Wenn Strato von PHP 8.2 → 8.3 wechselt (oder umgekehrt), **vendor/ neu generieren**:
einige Libraries sind versions-spezifisch. Sonst kommt `Class not found` oder
ähnliche Fehler.

---

## Was bei Laptop-Wechsel?

Der Composer-Workflow ist an die **lokale PHP-Installation** gebunden, nicht an
den Laptop. Auf einem neuen Rechner einmalig einrichten:

### 1. XAMPP installieren

https://www.apachefriends.org/ — Standardpfad `C:\xampp\` belassen, sonst die
Pfade in den Befehlen unten anpassen.

### 2. Benötigte PHP-Extensions aktivieren

In `C:\xampp\php\php.ini` folgende Zeilen finden und Semikolon entfernen:

```ini
extension=gd
extension=openssl
```

(`openssl` ist bei XAMPP meist bereits aktiv.)

### 3. Repository klonen / kopieren

Inklusive `app/public/lib/composer.json` und `composer.lock`. **Wichtig**:
`composer.lock` mitnehmen — sie pinnt die exakten Versionen, sodass alle
Entwickler dieselben Pakete bekommen.

### 4. composer.phar besorgen

Einmalig herunterladen:

```powershell
cd "<projekt>\app\lib"
Invoke-WebRequest -Uri "https://getcomposer.org/composer-stable.phar" -OutFile "composer.phar"
```

### 5. Install ausführen

```powershell
$env:OPENSSL_CONF = "C:\xampp\apache\conf\openssl.cnf"
& "C:\xampp\php\php.exe" composer.phar install --no-dev --optimize-autoloader
```

→ `vendor/` wird aus der `composer.lock` rekonstruiert. Identisch zu deinem
alten Laptop.

---

## VAPID-Keys — gehören NICHT zu Composer

Die VAPID-Keys sind separat und liegen in `app/public/config/config.php`:

```php
define('VAPID_PUBLIC_KEY',  '...');
define('VAPID_PRIVATE_KEY', '...');
```

**Diese werden EINMAL generiert und bleiben für immer gleich.** Wenn du sie
neu generierst, müssen alle bestehenden Push-Subscriptions (in der DB-Tabelle
`push_subscriptions`) gelöscht werden, weil sie an die alten Keys gebunden
sind und nicht mehr funktionieren.

Generierung (falls nötig — nicht beim Laptop-Wechsel!):

```powershell
$env:OPENSSL_CONF = "C:\xampp\apache\conf\openssl.cnf"
& "C:\xampp\php\php.exe" -r "
  require '<projekt>/app/lib/vendor/autoload.php';
  print_r(Minishlink\WebPush\VAPID::createVapidKeys());
"
```

---

## Was muss in Git eingecheckt werden?

| Datei | Git? | Begründung |
|---|---|---|
| `composer.json` | ✓ ja | Definiert Abhängigkeiten |
| `composer.lock` | ✓ ja | Pinnt exakte Versionen |
| `composer.phar` | ✗ nein | Kann jederzeit nachgeladen werden |
| `vendor/` | ✗ nein | Wird per `composer install` rekonstruiert |
| `.htaccess` (lib) | ✓ ja | Schützt vendor vor Web-Zugriff |

`.gitignore` im `lib/`-Ordner sollte enthalten:

```
composer.phar
vendor/
```

Auf Strato (FTP) ist es genau umgekehrt: `vendor/` muss hochgeladen werden,
weil dort kein Composer läuft.

---

## Troubleshooting

**Fehler: "zip extension is missing"**
Composer kann ohne zip arbeiten (klont via git). Wenn's stört: in `php.ini`
`extension=zip` aktivieren.

**Fehler: "Unable to create the key" beim VAPID-Generieren**
`OPENSSL_CONF` Umgebungsvariable nicht gesetzt. Vor dem Aufruf:
```powershell
$env:OPENSSL_CONF = "C:\xampp\apache\conf\openssl.cnf"
```

**Composer findet PHP nicht**
Direkt mit absolutem Pfad aufrufen:
`& "C:\xampp\php\php.exe" composer.phar <befehl>`

---

## Kurzfassung: Laptop-Wechsel-Checkliste

1. ☐ XAMPP installieren
2. ☐ `extension=gd` und `extension=openssl` in `php.ini` aktivieren
3. ☐ Projektordner kopieren (inkl. `composer.json` + `composer.lock`)
4. ☐ `composer.phar` einmalig nachladen
5. ☐ `composer install` ausführen
6. ☐ Fertig — alles wie vorher

Die VAPID-Keys in `config.php` und der `vendor/`-Ordner auf Strato müssen
**nicht** angefasst werden.
