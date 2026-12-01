# B-06 · Member-UI · „Mein Tracker"

**Modell**: Sonnet
**Abhängigkeiten**: B-02, B-03
**Folgeschritte**: —

## Ziel
Self-Service-Seite im Member-Bereich für Master und Slaves von Privat-Trackern.

## Neue Dateien / Einbettung
- Redaxo-Modul im Bereich „Fahrtenbuch" → neuer Tab **„Mein Tracker"** (analog zu bestehenden Statistik-/Rangliste-Tabs).
- Modul-Output: `redaxo/redaxo/data/addons/developer/modules/71 - Mein Tracker [NN]/output.php`

## Inhalte
1. **Liste der zugänglichen Tracker**:
   - Spalten: `display_name`, Rolle (Master/Slave), Akku, Letzter Kontakt, Status.
   - Nur Master sieht Bearbeiten-Button.

2. **Master-View pro Tracker**:
   - **Rename** (`display_name`) → POST `/api/tracker/owner/rename.php`.
   - **Slave-Verwaltung**: Tabelle + Mitgliedersuche (Autocomplete auf `members.name`),
     Hinzufügen/Entfernen via `/api/tracker/owner/slaves.php`.
   - **Standort-Editor** (pro Slot 0 und 1):
     - Leaflet-Map mit Marker-Drag für Geofence-Mittelpunkt.
     - Eingabefelder: Label, Radius (m), Speed-Threshold (m/s).
     - WLAN: SSID + Passwort-Feld (Passwort wird beim Speichern übertragen und serverseitig per `trackerEncryptWifi()` verschlüsselt; UI zeigt Passwort nie erneut, sondern „●●●●● [ändern]").
     - Speichern via `/api/tracker/owner/locations.php` PUT.

3. **Unclaimed-Sessions-Banner**:
   - Wenn offene Device-Sessions existieren → Hinweis „Du hast N Aufzeichnungen ohne Fahrt zugeordnet → zum Nachtragen-Modal springen".

## UX
- Bootstrap-Karten-Layout analog bestehender Tabs.
- Bei WLAN-Passwort: Toggle „Anzeigen/Verbergen" nur während der Eingabe; nie aus DB nachladen.
- Map-Picker: OpenStreetMap-Tiles, Click = Marker setzen, Radius-Kreis als Visualisierung.

## Test
- Master rename → neuer Name sichtbar, Audit-Log vorhanden.
- Slave ruft Seite auf → sieht Tracker read-only.
- Location-Edit mit Passwort → DB-Zeile hat `wifi_pass_enc` gefüllt, GET liefert Passwort nicht im Response.
