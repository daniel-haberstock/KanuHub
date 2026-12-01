# Kanuhub

Digitale Vereinsplattform für Kanu- und Kajakvereine, bestehend aus zwei PHP/MySQL-Anwendungen:

| Verzeichnis     | Anwendung | Lokal |
|-----------------|-----------|-------|
| `app/`          | **Vereins-App** (PWA für Mitglieder: Fahrten, Boote, Termine, Chat, News, Brett, Medien, Abstimmungen) + **Verwaltung** unter `/admin/` | http://localhost:8090 |
| `fahrtenbuch/`  | **Fahrtenbuch** (Bootshaus-Kiosk, Reservierungen, Schäden, Statistik, Admin unter `/admin/`, Mitgliederbereich unter `/statistik/`) | http://localhost:8091 |

Die App liest die Fahrtenbuch-Datenbank direkt mit und schreibt über die Fahrtenbuch-API (Bearer-Token `FAHRTENBUCH_API_KEY`).
Der Login der App läuft ebenfalls über das Fahrtenbuch (`/api/statistics/login.php`).

Dieses Repository enthält **keine Zugangsdaten und keine echten Vereinsdaten**. Alle Geheimnisse kommen aus Umgebungsvariablen (`.env`).

Dieses Repo ist die **Gesamt-Distribution mit Docker-Demo**. Die beiden Anwendungen gibt es zusätzlich als eigene Repos:

| Repo | Inhalt |
|------|--------|
| [KanuHub-App](https://github.com/daniel-haberstock/KanuHub-App) | Vereins-App (entspricht `app/`) |
| [KanuHub-Fahrtenbuch](https://github.com/daniel-haberstock/KanuHub-Fahrtenbuch) | Fahrtenbuch (entspricht `fahrtenbuch/`) |
| [KanuHub-Fahrtenbuch-Redaxo-Plugins](https://github.com/daniel-haberstock/KanuHub-Fahrtenbuch-Redaxo-Plugins) | REDAXO/YCom-Anbindung |
| [KanuHub-Kiosk](https://github.com/daniel-haberstock/KanuHub-Kiosk) | Bootshaus-Display (Raspberry Pi) |
| [KanuHub-Tracker](https://github.com/daniel-haberstock/KanuHub-Tracker) | GPS-Tracker-Firmware (ESP32-S3) |

---

## Screenshots

Alle Bilder stammen aus der lokalen Demo (frei erfundene Daten) und liegen unter `docs/screenshots/`:
`app/` gehört zur Vereins-App, `fahrtenbuch/` zum Fahrtenbuch.

### Fahrtenbuch – Version 1 (classic) und Version 2 im Vergleich

Das Layout wird im Fahrtenbuch-Admin umgeschaltet (`config/layout.php`: `classic` oder `v2`).

| Version 1 (classic) | Version 2 |
|---|---|
| ![Fahrtenbuch Version 1](docs/screenshots/fahrtenbuch/fahrtenbuch-v1-kiosk-uebersicht.png) | ![Fahrtenbuch Version 2](docs/screenshots/fahrtenbuch/fahrtenbuch-v2-kiosk-uebersicht.png) |

### Fahrtenbuch – Mitgliederbereich und Wetter

| Statistik | Rangliste | Errungenschaften |
|---|---|---|
| ![Statistik](docs/screenshots/fahrtenbuch/mitgliederbereich-02-statistik.png) | ![Rangliste](docs/screenshots/fahrtenbuch/mitgliederbereich-05-rangliste.png) | ![Errungenschaften](docs/screenshots/fahrtenbuch/mitgliederbereich-04-errungenschaften.png) |

| Wetter & Sturmwarnung | Fahrtenbuch-Admin |
|---|---|
| ![Wetter](docs/screenshots/fahrtenbuch/wetter-modal.png) | ![Admin](docs/screenshots/fahrtenbuch/fahrtenbuch-admin-02-boote.png) |

### Vereins-App (Smartphone)

| Start | Boote | Fahrt starten | Mitglieder |
|---|---|---|---|
| ![Start](docs/screenshots/app/app-02-start.png) | ![Boote](docs/screenshots/app/app-03-boote.png) | ![Fahrt starten](docs/screenshots/app/app-05-fahrt-starten.png) | ![Mitglieder](docs/screenshots/app/app-06-mitglieder.png) |

### Verwaltung

![Verwaltung](docs/screenshots/app/verwaltung-02-fahrtenbuch.png)

---

## Schnellstart (Docker)

Voraussetzung: Docker Desktop.

```bash
docker compose up -d --build
```

Das war's. Beim ersten Start werden beide Datenbanken aus `docker/db/dumps/` geladen
(Schema + Demo-Daten), es ist keine `.env` nötig – die Demo-Standardwerte stehen in `.env.example`.
Für eigene Werte `.env.example` nach `.env` kopieren und anpassen (überschreibt die Standardwerte).

| Dienst | URL | Zugang |
|--------|-----|--------|
| Vereins-App | http://localhost:8090 | `anna.vorstand@kanuhub.test` / `kanuhub` (Vorstand) |
| Verwaltung (App) | http://localhost:8090/admin/ | wie App, nur Vorstand |
| Fahrtenbuch (Kiosk) | http://localhost:8091 | Basic-Auth `kiosk` / `kiosk` (`FB_BASIC_USER/PASS`) |
| Fahrtenbuch-Admin | http://localhost:8091/admin/ | Basic-Auth wie oben, dann `admin` / `admin` |
| MariaDB | `localhost:3310` | `kanuhub` / `kanuhub-demo` (root: `kanuhub-root`) |

Alle 100 Demo-Mitglieder haben das Passwort `kanuhub`
(E-Mail-Schema `vorname.nachname@kanuhub.test`, Tabelle `kanuhub_fahrtenbuch.members`).
Vorstand: Mitglieder 1001–1003 (Anna Vorstand, Bernd Kassier, Clara Sportwart).

### Demo-Daten

Enthalten (frei erfunden):
- 100 Mitglieder (Aktiv, Jugend, Passiv, Ehren-, Gastmitglieder) inkl. App-Profil, Gruppen, Vorstand
- 40 Vereinsboote (Präfix `KH`, verschiedene Typen, Hersteller, Lagerplatz)
- 60 Privatboote (`owner_member_id` = Eigentümer)
- 820 abgeschlossene Fahrten (April 2025 bis heute, saisonal verteilt) inkl. Badges
- Gewässer, 9 Strecken, Fahrtenbuch-Admin

Die Daten stammen aus `seed/seed.php`. Neu erzeugen und als Dump ablegen:

```bash
docker compose exec web php /var/www/seed/seed.php
docker compose exec db sh -c 'mariadb-dump -uroot -p"$MARIADB_ROOT_PASSWORD" --skip-dump-date kanuhub_fahrtenbuch' > docker/db/dumps/fahrtenbuch.sql
docker compose exec db sh -c 'mariadb-dump -uroot -p"$MARIADB_ROOT_PASSWORD" --skip-dump-date kanuhub_app' > docker/db/dumps/app.sql
```

Ohne die beiden Dump-Dateien legt der erste Start ein **leeres** Schema an
(`fahrtenbuch/database/schema_current.sql` + `app/database/migrations/`).

### Nützliche Befehle

```bash
docker compose logs -f web           # PHP-/Apache-Logs
docker compose down                  # stoppen (Daten bleiben)
docker compose down -v               # stoppen + Datenbank löschen (beim nächsten Start neu)
```

---

## Konfiguration

`app/config/config.php` und `fahrtenbuch/config/config.php` lesen alle Werte per `getenv()`.
Die vollständige Liste mit Erklärungen steht in `.env.example`. Wichtig:

| Variable | Bedeutung |
|----------|-----------|
| `AUTH_MODE` | `local` = Login gegen `members.password` (Standard), `redaxo` = Login über REDAXO-YCom (`REDAXO_AUTH_API_URL`) |
| `FAHRTENBUCH_API_URL` | Adresse des Fahrtenbuchs – wird im Browser **und** serverseitig benutzt |
| `FAHRTENBUCH_API_KEY` | gemeinsamer Token App ↔ Fahrtenbuch (und REDAXO-Plugin) |
| `CLUB_NAME`, `CLUB_SHORT_NAME`, `CLUB_BOAT_PREFIX` | Vereinsname; Boote mit dem Präfix gelten als Vereinsboote |
| `SMTP_*`, `NOTIFY_MAIL_*` | Mailversand; leer = keine Mails |
| `SESSION_COOKIE_SECURE` | lokal `0` (kein HTTPS), produktiv weglassen |
| `YCOM_DB_*`, `REDAXO_*` | optionale REDAXO-Anbindung (Mitglieder-Sync, Termine, News) |
| `VAPID_*` | Web-Push; eigene Schlüssel erzeugen (`app/lib/composer.md`) |

### Klassisches Webhosting (ohne Docker)

1. `app/` und `fahrtenbuch/` je in ein eigenes (Sub-)Domain-Verzeichnis hochladen.
2. Datenbanken anlegen:
   - Fahrtenbuch: `fahrtenbuch/database/schema_current.sql`
   - App: Migrationen `app/database/migrations/*.sql` der Reihe nach (oder Web-Loader `app/database/loader.php`)
3. Werte entweder als Umgebungsvariablen setzen oder die Defaults in den beiden `config.php` anpassen
   (diese Dateien dann **nicht** mit Zugangsdaten committen).
4. `AuthUserFile` in `fahrtenbuch/.htaccess` und `fahrtenbuch/admin/.htaccess` auf den Serverpfad anpassen, `.htpasswd` anlegen.
5. In `app/lib/` `composer install` ausführen (Web-Push-Bibliothek).

---

## Struktur

```
app/                  Vereins-App (PWA) + Verwaltung (/admin)
  admin/pages/verein/ Vereinsverwaltung: Mitglieder, Familien, Beitragsordnung, Beitragslauf,
                      Offene Posten/Mahnwesen/SEPA (pain.008), Lagerplätze, Arbeitsstunden, Listen
  api/lib/verein.php  Logik + Tabellen (vv_*) der Vereinsverwaltung
  api/                JSON-API der App
  database/migrations App-Schema (Migrationen 001–052)
  cron/               Cronjobs (Erinnerungen, Sync, Backup …)
fahrtenbuch/          Fahrtenbuch (Kiosk, Admin, Statistik, API)
  database/           schema_current.sql (Gesamtschema) + Migrationen
  redaxo_plugin/      optionales REDAXO-Plugin (Auth/Members/Termine-API)
  hardware/, tracking/ GPS-Tracker (Hardware + Firmware-Planung)
docker/               Web-Image (PHP 8.2 + Apache, zwei VHosts), DB-Init und Demo-Dumps
seed/seed.php         Generator für die Demo-Daten
```

## Datenschutz & Zugangsdaten

Das Repository enthält keine Zugangsdaten, Server-Pfade, Domains, Backups, Logs, Uploads oder echte Personendaten.
Die Dumps unter `docker/db/dumps/` enthalten nur die frei erfundenen Demo-Daten aus `seed/seed.php`.
Alle Geheimnisse gehören ausschließlich in `.env` (nicht versioniert).

## Lizenz

[AGPL-3.0](LICENSE)
