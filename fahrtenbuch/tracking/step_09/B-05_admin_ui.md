# B-05 · Admin-UI · Ownership, Enrollment, Transfer

**Modell**: Sonnet
**Abhängigkeiten**: B-01, B-03
**Folgeschritte**: —

## Ziel
Ownership-Verwaltung für Admins in der bestehenden Tracker-Admin-UI.

## Änderungen

### `admin/tracker.php`
- Neue Spalte **Ownership** (Badge: „Club" grau, „Privat" blau) inkl. Owner-Name.
- Filter-Dropdown: Alle / Club / Privat.
- Neue Aktion „Als verkauft markieren" → öffnet Modal „Verkauf": wählt Mitglied als `owner_member_id`, setzt `ownership='private'`, markiert `aktiv=1`.

### `admin/tracker-edit.php`
- Neuer Tab **„Eigentum"**:
  - Feld `internal_name` (nur Admin).
  - `display_name` (read-only, aus Master-Einstellung).
  - Owner-Select (Mitglied), Slave-Liste (read-only).
  - Button **„Ownership-Transfer"** → Modal mit neuer Owner-Auswahl. Aktion:
    1. DELETE aus `tracker_access` (alle Slaves).
    2. UPDATE tracker.owner_member_id.
    3. Audit-Log (`action='ownership_transfer'`).
  - Button **„Zurück an Club"** → `ownership='club'`, `owner_member_id=NULL`, Slaves gelöscht.

### `admin/members.php`
- Neue Spalte „Privat-Tracker" mit Count (SELECT COUNT(*) FROM tracker WHERE owner_member_id=m.id).

## Sicherheit
- Alle neuen Actions POST mit CSRF-Token (bestehendes Muster).
- Bei Transfer Bestätigungsdialog („Alle Slave-Berechtigungen gehen verloren").

## Test
- Admin markiert Tracker als verkauft → Ownership=Privat, Owner sichtbar in Liste.
- Transfer an anderen User → alte Slaves weg.
- Zurück an Club → Spalte zurück auf „Club".
