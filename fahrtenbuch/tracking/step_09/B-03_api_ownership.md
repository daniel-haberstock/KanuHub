# B-03 · API Ownership (Slaves / Rename / Locations)

**Modell**: Sonnet
**Abhängigkeiten**: B-01
**Folgeschritte**: B-06

## Ziel
Endpunkte für den Master eines Privat-Trackers zur Selbstverwaltung.

## Neue Dateien
- `api/tracker/owner/_ownership.php` — gemeinsamer Include, liefert `requireMaster(trackerId)` und `requireMasterOrSlave(trackerId)`. Prüft `tracker.owner_member_id` bzw. `tracker_access` gegen die YCom-Session.
- `api/tracker/owner/slaves.php`
  - **GET** → Liste aller Slaves (`member_id, name, granted_at`).
  - **POST** `{member_id}` → Insert in `tracker_access` (Master-Auth, Limit 5/Tracker → 400 bei Überschreitung).
  - **DELETE** `?member_id=…` → Remove.
- `api/tracker/owner/rename.php`
  - **POST** `{display_name}` → UPDATE tracker SET display_name=…
  - Validierung: 1–64 Zeichen, kein HTML.
- `api/tracker/owner/locations.php`
  - **GET** → Liste `tracker_locations` des Trackers (ohne Passwort-Klartext).
  - **PUT** `{slot, label, lat, lon, radius_m, wifi_ssid, wifi_pass, speed_threshold_ms}` → Upsert. `wifi_pass` wird via `trackerEncryptWifi()` aus `includes/crypto.php` (B-02) verschlüsselt und in `wifi_pass_enc` gespeichert. Antwort enthält niemals Passwort.

## Rechte-Checks
- Slaves-Endpoints, Rename, Locations → nur Master.
- Slave darf eigene `/owner/*`-Endpunkte **nicht** nutzen (→ 403).
- Admin darf alles (Session-Flag `is_admin`).

## Audit
Jede Änderung → `tracker_audit`-Eintrag (B-13): action ∈ {slave_add, slave_remove, rename, location_edit}.

## Test
- Master fügt Slave hinzu → 200 + Eintrag in `tracker_access`.
- Slave ruft `/owner/slaves.php` POST → 403.
- Master setzt 6. Slave → 400 „Slave-Limit erreicht".
- Master ändert Location Slot 1 → GET liefert neue Werte, `wifi_pass` nicht im Response.
