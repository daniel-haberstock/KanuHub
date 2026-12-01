# C-03 · Firmware `rtc.h/.cpp`

**Modell**: Sonnet
**Abhängigkeiten**: A-05
**Folgeschritte**: C-06

## Ziel
Zuverlässige Zeit vor/ohne GPS-Fix und monotone Timestamps auf `tracker_points`.

## Library
Adafruit `RTClib` (leichtgewichtig, I²C) oder `uRTCLib`. Wahl egal, Interface identisch.

## API
```cpp
bool      rtcInit();                      // I²C-Init, prüft Kommunikation
uint32_t  rtcNowEpoch();                  // Unix-Time, 0 wenn unsync
bool      rtcIsValid();                   // DS3231 OSF-Flag
void      rtcAdjust(uint32_t epoch);      // set from GPS
```

## Zeit-Failover-Strategie

```cpp
uint32_t pointTimestamp(const GpsFix& fix) {
  if (fix.valid && fix.epoch_ms > 0) {
    uint32_t gpsEpoch = fix.epoch_ms / 1000;
    // Drift-Resync, max alle 10 min
    static uint32_t lastSync = 0;
    if (millis() - lastSync > 600000) {
      if (abs((int32_t)(gpsEpoch - rtcNowEpoch())) > 2) {
        rtcAdjust(gpsEpoch);
      }
      lastSync = millis();
    }
    return gpsEpoch;
  }
  // Kein Fix → RTC
  return rtcNowEpoch();
}
```

## Stromverbrauch
- Aktiv: ~150 µA (I²C-Betrieb vernachlässigbar).
- Backup via CR2032: ~0,84 µA — Zelle hält >8 Jahre.

## Fehlerbehandlung
- `rtcInit()` schlägt fehl → Log + `state = ERROR` nur, wenn Premium-Build; sonst ignorieren.
- OSF-Flag gesetzt (RTC nie gestellt) → erste GPS-Fix-Zeit übernehmen.

## Test
- Boot ohne GPS-Antenne → `tracker_points.ts` plausibel (aus RTC).
- Knopfzelle 5 min raus/rein → Zeit bleibt (±2 s Drift).
- 24 h Laufzeit: RTC-Drift <5 s.
