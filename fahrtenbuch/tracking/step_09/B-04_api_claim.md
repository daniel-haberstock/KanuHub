# B-04 · API Claim-Flow (Unclaimed Sessions ↔ Fahrten)

**Modell**: Sonnet
**Abhängigkeiten**: B-01
**Folgeschritte**: B-08

## Ziel
Vom Button gestartete Device-Sessions nachträglich einer Fahrt zuordnen.

## Endpunkte

### `api/tracker/unclaimed-sessions.php` — GET
Liefert offene Sessions (`source='device' AND unclaimed=1 AND trip_id IS NULL`) der Tracker, die der eingeloggte User nutzen darf (Master/Slave, oder Club-Tracker mit Flag).

**Response**:
```json
{
  "sessions": [
    { "id": 123, "tracker_id": 17, "tracker_name": "Danis Tracker",
      "started_at": "2026-04-19 08:12:00", "ended_at": "2026-04-19 10:05:00",
      "distance_m": 8420, "point_count": 1031 }
  ]
}
```

### `api/trips/claim-session.php` — POST
**Body**: `{ trip_id: INT, session_id: INT }`

Logik (Transaktion):
1. Prüfen: Trip gehört User, Session ist unclaimed + darf vom User beansprucht werden.
2. UPDATE `tracker_sessions SET trip_id=?, unclaimed=0 WHERE id=? AND unclaimed=1`.
3. `TrackAnalyzer::run($sessionId)` aufrufen, damit `tracker_stats` berechnet wird.
4. Optional `trips.distance` aktualisieren aus `tracker_stats.distance_m`, wenn Feld leer.
5. Audit-Log.

## Fehlerfälle
- Session schon geclaimt → 409.
- User darf Tracker nicht nutzen → 403.
- Trip-Datum weicht >7 Tage von Session-Zeit ab → 400 mit Warnung (Frontend kann Override anbieten).

## Test
- Device-Session anlegen (direkt in DB), /unclaimed-sessions → taucht auf.
- Claim via API → session hat trip_id, unclaimed=0, stats berechnet.
- Zweiter Claim-Versuch → 409.
