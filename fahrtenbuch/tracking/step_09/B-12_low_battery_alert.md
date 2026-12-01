# B-12 · Low-Battery-E-Mail-Alert

**Modell**: Sonnet
**Abhängigkeiten**: B-01
**Folgeschritte**: —

## Ziel
Master bekommt eine E-Mail, wenn sein Privat-Tracker länger als 24 h eine Restladung unter 15 % meldet — damit der Tracker nicht „tot" im Schrank liegt.

## Logik
In `api/tracker/heartbeat.php` nach UPDATE der Tracker-Felder:

```php
if ($tracker['battery_pct'] < 15
    && $tracker['ownership'] === 'private'
    && $tracker['owner_member_id']
    && ($tracker['last_low_battery_alert_at'] === null
        || strtotime($tracker['last_low_battery_alert_at']) < time() - 86400)) {
    sendLowBatteryMail($tracker);
    $db->prepare("UPDATE tracker SET last_low_battery_alert_at=NOW() WHERE id=?")
       ->execute([$tracker['id']]);
}
```

Wenn Batterie wieder >25 % → `last_low_battery_alert_at = NULL` (Reset für erneute Alerts).

## Mailtemplate
`includes/mail/low-battery.php`, Betreff: „Dein Tracker hat einen niedrigen Akkustand".
Text: `display_name`, Prozent, Link zu „Mein Tracker".

## Konfiguration
- Schwelle `TRACKER_LOW_BATTERY_PCT=15` in `config/tracker.php`.
- Cooldown `TRACKER_LOW_BATTERY_COOLDOWN_H=24`.

## Test
- Heartbeat mit `battery_pct=10` → E-Mail wird gesendet, `last_low_battery_alert_at` gesetzt.
- Zweiter Heartbeat binnen 24 h mit 10 % → keine Mail.
- Heartbeat mit 30 % → Reset-Feld → danach wieder Alert möglich.
