# Cronjobs – Fahrtenbuch

## YCom-Mitglieder-Sync

Synchronisiert täglich die Mitgliederdaten aus REDAXO YCom ins Fahrtenbuch.  
Neue Mitglieder werden angelegt, bestehende aktualisiert, aus YCom entfernte deaktiviert.

---

### Secret-Token

Der Token ist in `config/config.php` hinterlegt:

```
SYNC_SECRET_TOKEN = <SYNC_SECRET_TOKEN>
```

Damit kann `ycom-sync.php` ohne Admin-Login per HTTP aufgerufen werden.  
Token ändern → `config/config.php` anpassen, fertig.

---

### Variante 1 – PHP-CLI (empfohlen, wenn SSH-Zugang vorhanden)

```bash
0 3 * * * /usr/bin/php /pfad/zum/fahrtenbuch/admin/ycom-sync.php >> /pfad/zum/fahrtenbuch/admin/ycom-sync.log 2>&1
```

- Kein Token nötig
- Output landet in `admin/ycom-sync.log`

---

### Variante 2 – HTTP mit Token (wenn kein SSH-Zugang, z.B. Strato-Cronjob)

```bash
0 3 * * * wget -q -O /dev/null "https://fahrtenbuch.example.org/admin/ycom-sync.php?token=<SYNC_SECRET_TOKEN>"
```

oder mit curl:

```bash
0 3 * * * curl -s "https://fahrtenbuch.example.org/admin/ycom-sync.php?token=<SYNC_SECRET_TOKEN>" > /dev/null
```

- Token wird mit `hash_equals()` geprüft (timing-safe)
- Output landet in `admin/ycom-sync.log`

---

### Manuell anstoßen

**Im Admin-Backend** (kein Token nötig, Login erforderlich):  
→ Mitgliederliste → Button **„Jetzt synchronisieren"**  
Ergebnis wird direkt auf der Seite angezeigt.

**Browser direkt** (Login erforderlich):  
```
https://fahrtenbuch.example.org/admin/ycom-sync.php?debug=1
```

---

### Log-Datei

```
admin/ycom-sync.log
```

Enthält Zeitstempel + Statistik jedes Sync-Laufs (neu / aktualisiert / deaktiviert / Fehler).

---

## E-Mail Benachrichtigungen

Versendet täglich ausstehende Fahrten- und Wochen-Statistik-E-Mails aus der Queue.  
Mitglieder die noch auf aktiver Tour sind werden übersprungen (bleiben `pending` bis zum nächsten Lauf).

**Ablauf:**
1. Fahrt wird beendet → Queue-Eintrag in `email_notifications` angelegt (`pending`)
2. Cron läuft → versendet alle fälligen `pending`-Einträge
3. Nach Versand: Status `sent`; bei Fehler: `failed`
4. Wöchentliche E-Mails (`type=weekly`) laufen über dieselbe Queue,
   werden aber **nur im Zeitfenster Sonntag 21:00 – Montag 03:00** versendet

---

### Zeitfenster der Wochenstatistik

Der Queue-Eintrag für die Wochenstatistik entsteht bereits bei der **ersten
beendeten Fahrt der Woche** (`UNIQUE KEY` sorgt für genau einen Eintrag pro
Mitglied und Woche). Ohne Zeitfenster ginge er beim nächsten Lauf mitten in der
Woche zusammen mit der Fahrten-Mail raus.

Deshalb prüft `send-notifications.php` pro Eintrag:

- `type=trip` → wird bei **jedem** Lauf versendet
- `type=weekly` → nur **Sonntag ab 21:00 bis Montag 02:59**, sonst bleibt
  der Eintrag `pending` und geht beim nächsten passenden Lauf raus

Grenzen ändern: `WEEKLY_FROM_HOUR` / `WEEKLY_TO_HOUR` in
`admin/send-notifications.php`.

> **Wichtig:** Ein Lauf um 20:00 liegt **außerhalb** des Fensters. Es braucht
> daher einen **zweiten** Cron-Eintrag in der Sonntagnacht, sonst geht die
> Wochenstatistik nie raus.

---

### Variante 1 – PHP-CLI

```bash
# Fahrten-Mails, täglich
0 20 * * * /usr/bin/php /pfad/zum/fahrtenbuch/admin/send-notifications.php >> /pfad/zum/fahrtenbuch/admin/send-notifications.log 2>&1

# Wochenstatistik, Sonntagnacht (liegt im Fenster)
0 22 * * 0 /usr/bin/php /pfad/zum/fahrtenbuch/admin/send-notifications.php >> /pfad/zum/fahrtenbuch/admin/send-notifications.log 2>&1
```

---

### Variante 2 – HTTP mit Token (Strato-Cronjob)

```bash
# Fahrten-Mails, täglich
0 20 * * * wget -q -O /dev/null "https://fahrtenbuch.example.org/admin/send-notifications.php?token=<SYNC_SECRET_TOKEN>"

# Wochenstatistik, Sonntagnacht
0 22 * * 0 wget -q -O /dev/null "https://fahrtenbuch.example.org/admin/send-notifications.php?token=<SYNC_SECRET_TOKEN>"
```

---

### Manuell testen

```
https://fahrtenbuch.example.org/admin/send-notifications.php?token=<SYNC_SECRET_TOKEN>&debug=1
```

Der Debug-Kopf zeigt an, ob das Wochen-Fenster gerade offen ist.
Fenster für einen Test übergehen (versendet Wochen-Mails sofort):

```
...&token=<SYNC_SECRET_TOKEN>&debug=1&force_weekly=1
```

CLI: `php admin/send-notifications.php --force-weekly`

---

### Log-Datei

```
admin/send-notifications.log
```

Enthält Zeitstempel, member_id, type, reference_key und Ergebnis jedes Versands.

---

## Überfällige Veranstaltungen abschließen

Schließt Wanderfahrten / Regatten / Trainingslager, deren geplantes Enddatum länger
als die Karenzzeit zurückliegt **und** die keine offene Etappe mehr haben.
Ohne diesen Job bleiben sie dauerhaft im Dialog „Fahrt anschließen" stehen.

**Karenzzeit:** `SessionGroupManager::STALE_GRACE_DAYS` (Standard: 3 Tage)

**Nicht automatisch geschlossen** werden Veranstaltungen mit noch offenen Etappen —
dabei würden Distanzen erfunden. Diese erscheinen als Warnung in
`/admin/session-groups.php` und auf der Admin-Startseite und werden dort manuell
entschieden.

---

### Variante 1 – PHP-CLI

```bash
30 3 * * * /usr/bin/php /pfad/zum/fahrtenbuch/admin/close-stale-tours.php >> /pfad/zum/fahrtenbuch/admin/close-stale-tours.log 2>&1
```

---

### Variante 2 – HTTP mit Token

```bash
30 3 * * * wget -q -O /dev/null "https://fahrtenbuch.example.org/admin/close-stale-tours.php?token=<SYNC_SECRET_TOKEN>"
```

---

### Probelauf (ändert nichts, zeigt nur was passieren würde)

```
https://fahrtenbuch.example.org/admin/close-stale-tours.php?token=<SYNC_SECRET_TOKEN>&debug=1&dry=1
```

CLI: `php admin/close-stale-tours.php --dry`

---

### Log-Datei

```
admin/close-stale-tours.log
```

---

### Hinweis zum Normalfall

Der Cron ist nur das Sicherheitsnetz. Im Regelfall schließt sich eine Veranstaltung
bereits selbst, sobald sich der **letzte Teilnehmer abmeldet** — das passiert direkt
in `api/trips/end.php` über `SessionGroupManager::autoCompleteIfFinished()`.
Bei mehrtägigen Touren greift das erst ab dem geplanten Enddatum, damit eine
3-Tages-Wanderfahrt nicht schon am Abend von Tag 1 geschlossen wird.

---

## Wetterdaten (Wind, Pegel, Wassertemperatur)

Holt Wind-/Wetterdaten stündlich, Pegel + Wassertemperatur 1× täglich.  
Daten werden als JSON-Dateien in `data/weather/` gespeichert (kein DB-Zugriff).

**Quellen:**
- **Wind + Lufttemperatur:** Open-Meteo (kostenlos, kein API-Key) — aktuell + 24h-Vorschau
- **Pegel:** HVZ Baden-Württemberg, Station Radolfzell/Untersee (konfiguriert via `PEGEL_DRIVER` + `PEGEL_HVZ_ID`)
- **Wassertemperatur:** VOWIS Vorarlberg (konfiguriert via `WATERTEMP_URL`)

**Driver-System:** Pegel + Wassertemp sind in `admin/pegel-drivers/{PEGEL_DRIVER}.php` gekapselt.  
Für andere Gewässer: `bodensee.php` als Vorlage kopieren, anpassen, `PEGEL_DRIVER` in `config.php` setzen.

---

### Variante 1 – PHP-CLI (empfohlen)

```bash
0 * * * * /usr/bin/php /pfad/zum/fahrtenbuch/admin/fetch-weather.php >> /pfad/zum/fahrtenbuch/admin/fetch-weather.log 2>&1
```

---

### Variante 2 – HTTP mit Token

```bash
0 * * * * wget -q -O /dev/null "https://fahrtenbuch.example.org/admin/fetch-weather.php?token=<SYNC_SECRET_TOKEN>"
```

---

### Manuell testen

**Im Browser (Admin-Login):**
```
https://fahrtenbuch.example.org/admin/fetch-weather.php?debug=1
```

**Mit Token:**
```
https://fahrtenbuch.example.org/admin/fetch-weather.php?token=<SYNC_SECRET_TOKEN>&debug=1
```

---

### Log-Datei

```
admin/fetch-weather.log
```

Enthält Zeitstempel und Ergebnis jedes Fetch-Laufs (Wind, Pegel, Wassertemp).
