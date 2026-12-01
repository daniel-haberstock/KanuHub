# B-13 · OTA-Rollback + `tracker_audit`

**Modell**: Sonnet
**Abhängigkeiten**: B-01
**Folgeschritte**: —

## Ziel
Zwei Verlässlichkeits-Features:
1. Ein Audit-Log für sicherheitsrelevante Tracker-Ereignisse.
2. Automatischer Firmware-Rollback, wenn ein neuer Build nicht stabil läuft.

## Audit-Log

### Migration
```sql
CREATE TABLE tracker_audit (
  id               INT AUTO_INCREMENT PRIMARY KEY,
  tracker_id       INT NOT NULL,
  actor_member_id  INT NULL,
  action           VARCHAR(48) NOT NULL,
  payload_json     JSON NULL,
  ts               DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (tracker_id) REFERENCES tracker(id) ON DELETE CASCADE,
  INDEX idx_tracker_ts (tracker_id, ts)
);
```

### Events
| action               | Quelle (Step)  |
|----------------------|----------------|
| enrollment           | B-05           |
| ownership_transfer   | B-05           |
| slave_add / _remove  | B-03           |
| rename               | B-03           |
| location_edit        | B-03           |
| config_fetch         | B-02           |
| ota_start / _rollback| B-13           |
| factory_reset        | B-09           |

### Helper
`includes/tracker_audit.php`:
```php
function trackerAudit(int $trackerId, ?int $actor, string $action, array $payload = []): void;
```

### Admin-UI
In `admin/tracker-edit.php` neuer Tab „Historie" mit Audit-Liste (letzte 50 Events).

## OTA-Rollback (Firmware)

- ESP-IDF bietet `esp_ota_mark_app_valid_cancel_rollback()` / `esp_ota_mark_app_invalid_rollback_and_reboot()`.
- In `setup()` direkt nach Boot: `crash_counter` aus `nvs_cfg` lesen, +1, speichern.
- Nach erfolgreichem Durchlauf (z. B. 2 min ohne Crash, Heartbeat ok) → `crash_counter = 0` und `esp_ota_mark_app_valid_cancel_rollback()`.
- Wenn `crash_counter >= 3` beim nächsten Boot → `esp_ota_mark_app_invalid_rollback_and_reboot()` + Audit-Event `ota_rollback`.
- Server loggt Event beim nächsten Heartbeat (Header `X-Fw-Rollback: 1`).

## Test
- Audit: Slave hinzufügen → Eintrag in `tracker_audit`.
- Rollback: fehlerhafte Firmware flashen die in `setup()` `abort()` ruft → nach 3 Boots Rollback auf vorige Version.
