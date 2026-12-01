# B-08 · Claim-Flow im „Nachtragen"-Modal

**Modell**: Sonnet
**Abhängigkeiten**: B-04
**Folgeschritte**: —

## Ziel
Beim nachträglichen Eintragen einer Fahrt eine offene Device-Session zuordnen können.

## Datei
`fahrtenbuch_bootshaus/includes/modals/backlog-trip-modal.php` (Nachtragen-Modal)

## Änderungen
1. Beim Öffnen des Modals: GET `/api/tracker/unclaimed-sessions.php`.
2. Wenn Ergebnis nicht leer → neuer Abschnitt:
   ```html
   <div class="alert alert-info">
     Du hast <b>N</b> Tracker-Aufzeichnung(en) ohne Fahrt-Zuordnung.
     <select name="session_id">
       <option value="">— Keine Zuordnung —</option>
       <!-- dynamisch gefüllt mit Label: „19.04. 08:12, 8,42 km, 1:53 h" -->
     </select>
   </div>
   ```
3. Beim Submit: wenn `session_id != ""` → nach `api/trips/create.php` zusätzlich
   `api/trips/claim-session.php` aufrufen. Bei Fehler: Toast, Fahrt bleibt trotzdem angelegt.

## UX
- Abstand zwischen Fahrt-Datum und Session-Datum: wenn >7 Tage → Warnhinweis, User muss explizit bestätigen.
- Auto-Fill: bei Auswahl einer Session kann Distanz/Start-/End-Zeit aus Session vorgefüllt werden (nur wenn Felder leer).

## Test
- Device-Session anlegen, Nachtragen-Modal öffnen → Banner erscheint, Dropdown enthält Session.
- Fahrt mit Zuordnung speichern → Session `trip_id` gesetzt, stats berechnet.
- Keine offenen Sessions → Banner nicht sichtbar.
