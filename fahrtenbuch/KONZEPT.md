# Kanuhub Fahrtenbuch — Beta Migration Konzept

## Ziel
Bestehendes PHP-Fahrtenbuch (`/fahrtenbuch_bootshaus`) in das neue Design (`Kanuhub Fahrtenbuch v2`) überführen, ohne das produktive System zu stören.

## Strategie
- **Vollständige Kopie:** Komplettes Backend (PHP/API/Admin/DB-Migrationen/Assets) wird in `fahrtenbuch_bootshaus_beta/` kopiert. **Keine Verweise**, kein Symlink — Beta ist eigenständig.
- **Frontend:** PHP-Templates mit neuem CSS-Design. **Kein React, kein Babel, kein Build-Prozess.** Interaktivität via jQuery + Bootstrap 5 (wie im Original), ergänzt durch Vanilla JS für neue Modals.
- **Design-Übernahme:** Farben, Tokens, Layout, Typografie aus `Kanuhub Fahrtenbuch v2.html` als CSS Custom Properties — Bootstrap-Defaults damit überschreiben.
- **Kiosk-kompatibel:** Läuft in Chromium auf Ubuntu ohne Node/npm. Keine externen Build-Dependencies. Leicht wartbar von PHP-Entwicklern.
- **Parallelbetrieb:** Beta läuft unter `/fahrtenbuch_bootshaus_beta/`, altes Fahrtenbuch unter `/fahrtenbuch_bootshaus/` bleibt unverändert lauffähig — beide gegen **dieselbe DB**.
- **DB-Constraint (KRITISCH):**
  - **Nur additive Änderungen** (`CREATE TABLE`, `ALTER TABLE ADD COLUMN`).
  - **Verboten:** Spalten/Tabellen umbenennen, löschen, Typen ändern, NOT-NULL nachträglich, bestehende Defaults ändern.
  - Neue Felder bekommen `DEFAULT NULL` oder einen sicheren Default.
- **Auth:** Wiederverwendung der REDAXO/YCom-Login-Logik (`stats_member_id` Session). Sessions getrennt (Pfad `/fahrtenbuch_bootshaus_beta/`).
- **Endspiel:** Beta produktionsreif → alten Ordner löschen, Beta umbenennen. Kein Flickwerk.

## Architektur

```
fahrtenbuch_bootshaus_beta/
├── index.php                    Neue PHP-Hauptseite (3-Spalten-Layout, neues Design)
├── logout.php, fahrt.php        Kopie aus altem Fahrtenbuch
├── config/                      Kopie + BETA_MODE + APP_BASE_PATH
├── api/                         VOLLSTÄNDIGE KOPIE aller PHP-Endpunkte
├── admin/                       VOLLSTÄNDIGE KOPIE des Admin-Bereichs (PHP)
├── includes/                    Kopie (BadgeChecker, EfbSync, functions.php, modals/, phpmailer/)
├── database/                    Kopie (schema.sql, migrations/, *.sql)
├── tracking/, statistik/        Kopien
├── firmware/, hardware/         Kopien
├── assets/
│   ├── badges/, icons/, images/ Kopien
│   ├── logo.png                 Kopie
│   ├── css/
│   │   ├── app.css              NEU: Design-Tokens + neues Layout (Custom Properties)
│   │   ├── style.css            Kopie (für Admin-Bereich)
│   │   └── badges.css           Kopie
│   └── js/
│       ├── app.js               NEU: Initialisierung, Event-Binding, Modal-Controller
│       ├── boats.js             NEU: Bootsliste AJAX, Filter
│       ├── trips.js             NEU: Fahrt starten/beenden/anschließen (Wizard-Logik)
│       ├── member.js            NEU: Mitgliederbereich (Tabs, Statistik, Badges)
│       └── legacy/              Alte JS-Dateien (für Admin-Bereich)
├── includes/
│   └── partials/                NEU: PHP-Includes für Layout-Teile
│       ├── header.php
│       ├── boat_sidebar.php
│       ├── dashboard.php
│       ├── status_panel.php
│       └── modals.php
├── KONZEPT.md / tasks/
└── README.md, *.md
```

## Implementierungsansatz

**PHP rendert:** Grundstruktur, Server-seitige Daten (Session, Config, initiale Bootsliste), HTML-Skelett der 3 Spalten.

**jQuery/AJAX:** Nachladen von Echtzeit-Daten (aktive Fahrten, Verfügbarkeit), Modal-Submit, Polling.

**CSS:** Bootstrap 5 bleibt als Basis. `app.css` überschreibt mit neuen Design-Tokens aus v2 (Farben, Fonts, Border-Radius, Shadows). Kein SASS, nur plain CSS mit Custom Properties.

**Modals:** Bootstrap-Modal-Komponenten, Wizard-Logik in `trips.js`.

## Komponentenmapping (alt → neu)

| Alt (PHP)                         | Neu (PHP + CSS)              | API                                |
|-----------------------------------|------------------------------|------------------------------------|
| `index.php` 3-Spalten             | `index.php` + Partials       | —                                  |
| Bootsliste links                  | `partials/boat_sidebar.php`  | `/api/boats/available.php`         |
| Aktionsbuttons mitte              | `partials/dashboard.php`     | —                                  |
| Statuslisten rechts               | `partials/status_panel.php`  | `/api/trips/active.php` etc.       |
| Modal "Neue Fahrt"                | Bootstrap Modal + trips.js   | `/api/trips/create.php`            |
| Modal "Reservieren"               | Bootstrap Modal + app.js     | `/api/reservations/*`              |
| Modal "Fahrt beenden"             | Bootstrap Modal + trips.js   | `/api/trips/end.php`               |
| Mitgliederbereich (Tabs)          | PHP-Seite + member.js        | `/api/statistics/*`, `/api/badges/*` |
| Arbeitsdienst                     | Tab in Mitgliederbereich     | `/api/work-duty/*`                 |
| Termine (REDAXO)                  | Dashboard-Block              | `/api/events/upcoming.php`         |
| Wetter / Sturmwarnung             | Header                       | `/api/proxy/*`                     |

## Phasen

1. **Phase 0 — Setup & Inventar** (Tasks 00–02)
   - Vollständige Kopie des Backends
   - CSS Design-Tokens
2. **Phase 1 — Layout-Shell** (Task 03)
   - 3-Spalten PHP-Template, Header, Footer
3. **Phase 2 — Hauptansicht** (Tasks 04–07)
   - BoatSidebar, Dashboard, StatusPanel, Wetter/Termine
4. **Phase 3 — Modals & Workflows** (Tasks 08–12)
   - Alle Modals als Bootstrap + JS-Wizard
5. **Phase 4 — Mitgliederbereich** (Tasks 13–15)
   - PHP-Seite mit Tabs, Statistik, Badges, Fahrten, Einstellungen
6. **Phase 5 — Integration & Test** (Task 16)

## Task-Index (siehe `tasks/`)

| #  | Datei                          | Modell      | Phase |
|----|--------------------------------|-------------|-------|
| 00 | `00_API_INVENTAR.md`           | Sonnet 4.6  | 0     |
| 01 | `01_setup.md`                  | Sonnet 4.6  | 0     |
| 02 | `02_design_tokens.md`          | Haiku 4.5   | 0     |
| 03 | `03_layout_shell.md`           | Sonnet 4.6  | 1     |
| 04 | `04_boat_sidebar.md`           | Sonnet 4.6  | 2     |
| 05 | `05_dashboard.md`              | Sonnet 4.6  | 2     |
| 06 | `06_status_panel.md`           | Haiku 4.5   | 2     |
| 07 | `07_termine_wetter.md`         | Sonnet 4.6  | 2     |
| 08 | `08_boat_detail.md`            | Haiku 4.5   | 3     |
| 09 | `09_starttrip.md`              | Sonnet 4.6  | 3     |
| 10 | `10_endtrip.md`                | Sonnet 4.6  | 3     |
| 11 | `11_jointrip.md`               | Haiku 4.5   | 3     |
| 12 | `12_reserve_login.md`          | Haiku 4.5   | 3     |
| 13 | `13_member_area.md`            | Sonnet 4.6  | 4     |
| 14 | `14_member_tabs.md`            | Sonnet 4.6  | 4     |
| 15 | `15_arbeitseinsatz.md`         | Haiku 4.5   | 4     |
| 16 | `16_integration_test.md`       | Sonnet 4.6  | 5     |

## Modell-Wahl Begründung
- **Sonnet 4.6:** Komplexe JS-Wizard-Logik (Trip-Start/End mit Multi-Step), Layout-Shell, Mitgliederbereich mit Statistik.
- **Haiku 4.5:** Darstellungs-Komponenten, einfache Modals, reine CSS-Arbeit.

## Reihenfolge & Abhängigkeiten
```
00, 01, 02 → 03 → 04, 05, 06, 07 → 08, 09, 10, 11, 12 → 13, 14, 15 → 16
                    (parallel)          (parallel)          (parallel)
```

---

## Layout-Switcher (implementiert 2026-05)

### Ziel
Admin kann zwischen zwei Layouts umschalten ohne Code-Änderung.

### Architektur
```
index.php                          Router: lädt gemeinsame Ressourcen, wählt Layout
layouts/v2/                        Neues Design (CSS Custom Properties, Partials)
  index.php                        HTML-Template (nutzt Variablen vom Router)
  partials/                        header, boat_sidebar, dashboard, status_panel, modals
layouts/classic/                   Klassisches Layout (1:1-Adaption des Originals)
  index.php                        HTML-Template + Kiosk-Logout
  css/                             style.css, badges.css, fahrt_track.css
  js/                              Alle JS-Dateien mit gepatchten APP_BASE_PATH-Pfaden
assets/vendor/jquery/              jQuery 3.7.0 lokal (Kiosk-kompatibel)
database/migrations/               2026-05_app_settings.sql (additive Tabelle)
admin/layout-settings.php          Admin-UI: Schalter + Vorschau-Buttons
logs/layout_changes.log            Audit-Log aller Layout-Wechsel
```

### Umschalten
- **Admin-UI:** `/admin/layout-settings.php` → Layout speichern
- **Vorschau:** `/?ui=v2` oder `/?ui=classic` (Cookie, 1h, nur aktueller Tab)
- **Reset:** `/?ui=reset` löscht den Cookie

### DB-Setting
Tabelle `app_settings`, Key `ui_layout`, Wert `v2` (Default) oder `classic`.

### Wichtige Constraints
- JS-Dateien in `layouts/classic/js/` verwenden `window.APP_BASE_PATH + '/api/...'` (gepatcht)
- Classic-Layout macht Kiosk-Logout (Session-Destroy bei Seitenaufruf), v2 nicht
- CSS strikt isoliert: v2 lädt nur `app.css`, classic lädt nur `style.css`
- Router fällt automatisch auf v2 zurück wenn Layout-Datei fehlt
