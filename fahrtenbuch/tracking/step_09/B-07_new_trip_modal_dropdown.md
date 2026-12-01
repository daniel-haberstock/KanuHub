# B-07 · Tracker-Dropdown im `new-trip-modal`

**Modell**: Sonnet
**Abhängigkeiten**: B-01
**Folgeschritte**: —

## Ziel
Beim Fahrtstart auswählen können, mit welchem Tracker gefahren wird.

## Datei
`fahrtenbuch_bootshaus/includes/modals/new-trip-modal.php`

## Änderung
Neues Select-Feld **„Tracker"** (optional, Default „Kein Tracker"):

```html
<select name="tracker_id" id="new-trip-tracker">
  <option value="">— Kein Tracker —</option>
  <optgroup label="Club-Tracker" id="opt-club"></optgroup>
  <optgroup label="Meine Tracker" id="opt-private"></optgroup>
</select>
```

## Datenversorgung
Neuer Endpoint `api/tracker/selectable.php` (GET) liefert:
```json
{
  "club":    [{ "id": 3,  "name": "Club #3 (87 %)" }, ...],
  "private": [{ "id": 17, "name": "Danis Tracker",  "role": "master" }, ...]
}
```
- Club-Tracker nur wenn `members.tracker_allowed=1` UND `battery_pct>=30`.
- Privat-Tracker: alle an denen User Master/Slave ist UND aktiv UND `battery_pct>=30`.

## Submit
`api/trips/create.php` nimmt neues Feld `tracker_id` entgegen. Nach erfolgreichem Trip-Insert → interner Aufruf von `assign.php` mit (`trip_id`, `tracker_id`, `member_id`).

## UX
- Wenn nur ein Tracker auswählbar → automatisch vorselektiert.
- Wenn alle Batterien <30 % → Dropdown mit Hinweis „Alle Tracker schwach geladen".

## Test
- User mit `tracker_allowed=0` sieht nur „Meine Tracker" (oder leer).
- Neuer Trip mit Tracker → `tracker_sessions`-Zeile mit `source='web'`, Status `assigned`.
