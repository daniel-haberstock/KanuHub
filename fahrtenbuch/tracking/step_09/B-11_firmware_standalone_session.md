# B-11 · Firmware · Standalone-Session bei Button-Start

**Modell**: Opus
**Abhängigkeiten**: A-04, B-09
**Folgeschritte**: B-14

## Ziel
Button-Press in IDLE ohne Server-Assignment startet eine lokale „Device-Session". Upload erzeugt serverseitig einen `tracker_sessions`-Eintrag mit `source='device', unclaimed=1, trip_id=NULL`.

## Logik im `main.cpp`

```cpp
void onButtonShort() {
  if (state == IDLE || state == ARMED) {
    if (hasServerAssignment()) {
      startServerSession();      // bisheriges Verhalten
    } else {
      startDeviceSession();      // NEU
    }
  } else if (state == RECORDING) {
    stopSessionAndUpload();
  }
}

void startDeviceSession() {
  currentSession.source      = SESSION_DEVICE;
  currentSession.nonce       = randomNonce();
  currentSession.started_at  = rtcOrGpsTime();
  currentSession.trip_id     = 0;  // kein Web-Trip
  state = RECORDING;
}
```

## Upload-Flow

Beim `points.php`-POST einer Device-Session:
- Header `X-Session-Source: device` zusätzlich zu den bisherigen HMAC-Headern.
- Body enthält `nonce` und `started_at`, anstelle eines `trip_id`.

### Serverseitige Ergänzung (`api/tracker/points.php`)
Wenn kein Session-Record vorhanden + Header `X-Session-Source: device`:
```sql
INSERT INTO tracker_sessions
  (tracker_id, member_id, started_at, status, source, unclaimed, nonce)
VALUES
  (?, ?, ?, 'active', 'device', 1, ?)
ON DUPLICATE KEY UPDATE id=id;   -- idempotent über (tracker_id,nonce)
```
- `member_id` = `tracker.owner_member_id` (oder NULL bei Club-Tracker).
- Danach normale Point-Insert-Logik.

## Doppelstart-Schutz
Wenn eine Web-Session mit Status `assigned` in `/job.php` geliefert wird, wird ein Button-Short ignoriert (LED kurz rot blinkt als Feedback).

## Persistenz
Device-Session-State (nonce, started_at, Punkt-Puffer) im LittleFS speichern, damit auch nach Stromausfall der Upload nachholbar ist.

## Test
1. Tracker ohne Web-Session → Button-Short → RECORDING, LED grün.
2. Fahrt, Button-Short → UPLOAD, Server legt Session mit `source='device', unclaimed=1` an.
3. Nachtragen im Fahrtenbuch → Session claimbar (B-04/B-08).
