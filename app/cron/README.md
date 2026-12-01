# Cronjobs – Kanuhub App

## Schutz: Basic-Auth für alle Cronjobs

Alle PHP-Skripte in `cron/` sind per `.htaccess` mit HTTP-Basic-Auth geschützt.

**Setup einmalig (auf Strato):**

1. `.htpasswd` im `cron/`-Ordner anlegen (siehe `.htpasswd.example`):
   ```
   htpasswd -bc .htpasswd khcron MeinSicheresPasswort
   ```
   Falls kein SSH-Zugang: Datei lokal mit z.B. https://hostingcanada.org/htpasswd-generator/
   erzeugen und per FTP hochladen.

2. In `cron/.htaccess` den `AuthUserFile`-Pfad auf den **absoluten Strato-Pfad** ändern,
   z.B. `/mnt/web5xx/<user>/htdocs/cron/.htpasswd`.

3. Test: `https://app.example.org/cron/sync_mitglieder.php` öffnen
   → Browser fragt nach Login. Mit Basic-Auth-Credentials einloggen → Skript läuft.

**Cronjob-Aufruf** (Strato Cron-Verwaltung):

- **CLI-Variante (bevorzugt — kein Auth nötig):**
  ```
  0 4 * * * /usr/bin/php /mnt/web5xx/<user>/htdocs/cron/sync_mitglieder.php >> /mnt/web5xx/<user>/htdocs/cron/sync_mitglieder.log 2>&1
  ```

- **HTTP-Variante (mit Basic-Auth):**
  ```
  0 4 * * * curl -s -u cronuser:MeinSicheresPasswort "https://app.example.org/cron/sync_mitglieder.php" > /dev/null
  ```

- **Manueller Test im Browser:** Datei direkt aufrufen → Browser-Login.

---

## Mitglieder-Sync vom Fahrtenbuch

Ruft die REDAXO-YCom-Tabellen direkt ab (`YCOM_DB_*`) und schreibt Mitglieder in `bekannte_nutzer`.

### Strato Cronjob

```
0 4 * * * /usr/bin/php /pfad/zu/htdocs/cron/sync_mitglieder.php >> /pfad/zu/htdocs/cron/sync_mitglieder.log 2>&1
```

Läuft täglich um 04:00 Uhr.

### Manueller Test

```
https://app.example.org/cron/sync_mitglieder.php?debug=1
```
(Browser fragt nach Basic-Auth.)

### Log-Datei

`cron/sync_mitglieder.log` (per .htaccess vor Web-Zugriff geschützt)

---

## Termin-Erinnerungen

Sendet Push-Reminder. Cron läuft **stündlich**, der Slot-Check intern entscheidet was fällig ist.

### Strato Cronjob

```
0 * * * * /usr/bin/php /pfad/zu/htdocs/cron/termin_erinnerungen.php >> /pfad/zu/htdocs/cron/termin_erinnerungen.log 2>&1
```

**Welcher Block läuft wann?**
- 06:00–22:00: 2-Stunden-vorher-Reminder (Termine die in 1h45–2h45 starten)
- 09:00–10:00: 2W / 1W / 1T-Voraus-Reminder (gesteuert per `termine_meta.reminder_modi`) **+ Merken-Reminder** (1W / 1T für vorgemerkte Termine)
- 19:00–22:00: zusätzlich Vortag-19h-Reminder (Legacy-Block, Termine morgen)
- 23:00–05:00: Stille Zeit, kein Push

### Manueller Test

```
https://app.example.org/cron/termin_erinnerungen.php?debug=1
```

### Voraussetzungen

- Migration 019 ausgeführt (`termin_erinnerungen_versendet` Tabelle + `termin_erinnerung` Spalte in `bekannte_nutzer`)
- Migration 023 ausgeführt (`termin_cache` Tabelle für 2h-Reminder)
- Migration 025 ausgeführt (`termine_meta.reminder_modi` für 2W/1W/1T)
- Migration 026 ausgeführt (`termin_merken` Tabelle für Vormerkungen)
- VAPID-Keys in `config/config.php` gesetzt
- `lib/vendor/` (composer install) vorhanden
- Termin-Cache wird automatisch befüllt sobald jemand die Termine-Seite öffnet (`/api/termine/`)

### Log-Datei

`cron/termin_erinnerungen.log`

### Implementiert
- **Opt-in-Reminder** (User die sich aktiv angemeldet haben)
- **Opt-out-Trainings-Reminder**: Trainingsgruppen-Mitglieder die NICHT abgemeldet sind bekommen automatisch Reminder. Termine werden direkt im Cron aus Bootshaus + REDAXO API abgerufen, mit `termin_mapping` (Pattern) und `termine_meta` (Override) auf Trainingsgruppe gemappt.
- **2-Stunden-vorher-Reminder**: nutzt `termin_cache` (gefüllt vom regulären Termine-API-Aufruf), sucht Termine im 1h45–2h45-Fenster, sendet Push an Opt-in-Anmeldungen + Opt-out-Gruppen-Mitglieder (dedupliziert mit Vortag-Reminder, eigener `typ='zwei_stunden'` für Idempotenz)

---

## DB-Backup

Erstellt täglich einen gzip-komprimierten Dump der App-Datenbank in `app/backups/`.

- Bevorzugt `mysqldump` (schnell, vollständig)
- Fallback: PHP-PDO-Dump (langsamer, falls mysqldump nicht im Pfad)
- Retention: letzte 14 Tagesbackups + 12 Monatsbackups (1. eines Monats)
- Backup-Verzeichnis ist per `.htaccess` vor Web-Zugriff geschützt
- Idempotent: zweiter Aufruf am gleichen Tag bricht ab (Datei existiert)

### Strato Cronjob

Täglich um 03:30 Uhr (vor dem Mitglieder-Sync, der um 04:00 läuft):

```
30 3 * * * /usr/bin/php /pfad/zu/htdocs/cron/db_backup.php >> /pfad/zu/htdocs/cron/db_backup.log 2>&1
```

### Manueller Test

```
https://app.example.org/cron/db_backup.php?debug=1
```

### Log-Datei

`cron/db_backup.log`

---

## Nachtruhe für Pushes (23–7 Uhr)

Automatische Pushes aus Crons gehen zwischen 23:00 und 06:59 Uhr nicht raus. Sie werden ab 7 Uhr nachgeholt. Grundlage ist `push_ruhezeit()` in `api/lib/push.php` mit den Konstanten `PUSH_RUHE_VON` und `PUSH_RUHE_BIS`.

| Cron | Verhalten in der Nachtruhe |
|---|---|
| Reservierungs-Erinnerung | wird beim Lauf ab 7 Uhr gesendet; Vortags-Erinnerung bis 12 Std. vor Beginn, 2-Stunden-Erinnerung bis 45 Min. vor Beginn |
| Termin-Erinnerung (2 Std. vorher) | erst ab 7 Uhr |
| Badges | Lauf wird übersprungen, der nächste Lauf ab 7 Uhr sendet |
| News | `push_gesendet` bleibt 0; ab 7 Uhr werden veröffentlichte News der letzten 24 Std. ohne Push nachgeholt |
| Fahrt eingetragen | der erste Lauf um 7 Uhr schaut 9 Std. zurück |

**Nicht betroffen:** SOS und Chat-Nachrichten. Die gehen immer sofort raus.

---

## Reservierungs-Reminder (Boote)

Sendet Push-Erinnerungen an die Person, die reserviert hat. Reservieren lassen sich nur Vereinsboote.

- **1 Tag vorher**, nur wenn die Reservierung mindestens 24 Stunden vor Beginn angelegt wurde. Wer am Vorabend bucht, bekommt keine.
- **2 Stunden vorher**, nur wenn die Reservierung mindestens 2 Stunden vor Beginn angelegt wurde. Wer 30 Minuten vorher bucht, bekommt keine.
- Der Buchungszeitpunkt ist `boat_reservations.created_at`. Er wird per `fb_db()` gelesen, weil die API ihn nicht mitliefert.

- **Kein eigener Strato-Cronjob nötig.** Die Erinnerung läuft stündlich mit `termin_erinnerungen.php`, vor dessen Zeitfenster-Prüfung.
- **Zeitfenster:** Bei stündlichem Lauf kommt der Push in einem Fenster von ±30 Minuten, also 24,5 bis 23,5 bzw. 2,5 bis 1,5 Stunden vor Beginn.
- **Empfänger:** Die Fahrtenbuch-`member_id` wird über `membership_no` dem App-User (`bekannte_nutzer`) zugeordnet.
- **Idempotent:** über `reservierung_erinnerungen_versendet` mit `typ` = `tag_vorher` bzw. `zwei_stunden` (Migration 031 + 049, wird von der Logik selbst abgesichert).
- **Code:** `api/lib/reservierung_erinnerung.php`
- **Daten:** Fahrtenbuch-API `/api/boats/reserved.php` mit dem Feld `start_iso`.

### Manueller Test

```
https://app.example.org/cron/reservierung_erinnerungen.php?debug=1
```

### Log

- In `cron/termin_erinnerungen.log` als Zeile „Reservierungen: …“.
- Bei manuellem Aufruf in `cron/reservierung_erinnerungen.log`.

---

## Engagement-Crons (neu im Sprint 2026-05)

### Badge-Check (täglich)
Prüft pro aktivem Mitglied auf neue Badges und sendet Push.
```
0 7 * * * /usr/bin/php /pfad/zu/htdocs/cron/badge_check.php
```

### Challenge-Meilensteine (täglich)
Prüft Vereins-Saison-Challenge auf erreichte Schwellen (25/50/75/100%) und pusht.
```
0 18 * * * /usr/bin/php /pfad/zu/htdocs/cron/challenge_check.php
```

### Nach-Fahrt-Push (alle 15 min)
Sendet pro abgeschlossener Fahrt einen personalisierten Push an alle Crew-Mitglieder
mit Saison-Vergleich + Vorjahr + Ranglisten-Position.
```
0,15,30,45 * * * * /usr/bin/php /pfad/zu/htdocs/cron/fahrt_push.php
```

### Geburtstage (täglich, früh)
Push an Vorstand + Glückwunsch an User selbst.
```
30 7 * * * /usr/bin/php /pfad/zu/htdocs/cron/geburtstage.php
```

---

## News-Sync (REDAXO-News-Addon → App)

Liest aus der Tabelle `REDAXO_NEWS_TABLE` (Default `rex_news`) (REDAXO-DB direkt via `YCOM_DB_*`) und übernimmt News in
die App-DB. Bei NEUEN published-News wird sofort ein Push an alle aktiven User mit
`news_benachrichtigung=1` gesendet (User-Toggle wird respektiert).

- Idempotent über `news.rex_id` (UNIQUE)
- Status-Wechsel `draft → published` löst nachträglich einen Push aus
- Status-Wechsel `published → draft/archived` setzt `veroeffentlicht=0` (App-News verschwindet)
- Updates an Titel/Inhalt werden nachgezogen, **kein erneuter Push**

### Voraussetzungen

- Migration 029 (`news.rex_id` + `news.push_gesendet`)
- Migration 030 (`news.bild` / `link_extern` / `button_label` / `slug` / `sticky`)
- Migration 027 (`bekannte_nutzer.news_benachrichtigung`)
- `YCOM_DB_*` in `config.php`
- `REDAXO_MEDIA_URL` + `REDAXO_NEWS_DETAIL_URL` in `config.php` (für Bilder + Web-Deep-Link)
- News-Addon im REDAXO installiert (>= 1.1.0 für `button_label`)

### Strato Cronjob

Alle 5 Minuten — News werden zeitnah gepusht:

```
*/5 * * * * /usr/bin/php /pfad/zu/htdocs/cron/news_sync.php >> /pfad/zu/htdocs/cron/news_sync.log 2>&1
```

### Manueller Test

```
https://app.example.org/cron/news_sync.php?debug=1
```

### Log-Datei

`cron/news_sync.log`
