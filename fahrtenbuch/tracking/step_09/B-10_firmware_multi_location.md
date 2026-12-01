# B-10 · Firmware · Multi-Location-FSM

**Modell**: Opus
**Abhängigkeiten**: B-02, B-09
**Folgeschritte**: B-14, C-04, C-06

## Ziel
Tracker unterstützt zwei Standorte (Slots 0/1), wählt automatisch den passenden Geofence und das passende WLAN.

## Kernlogik

```cpp
int selectActiveSlot(const ConfigV2& cfg, const GpsFix& fix) {
  if (!fix.valid) return lastActiveSlot;  // Persistent während No-Fix
  int best = -1;
  double bestDist = 1e9;
  for (int i = 0; i < 2; i++) {
    if (cfg.locations[i].wifi_ssid[0] == 0) continue;
    double d = haversine(fix.lat, fix.lon,
                         cfg.locations[i].lat, cfg.locations[i].lon);
    if (d < cfg.locations[i].radius_m && d < bestDist) {
      bestDist = d; best = i;
    }
  }
  return best;   // -1 wenn außerhalb beider
}
```

## Änderungen in `main.cpp`
- Globaler `int activeSlot` wird nach jedem GPS-Fix aktualisiert.
- Geofence-Enter/Exit-Logik pro Slot (Hysterese bleibt bestehend: 5 s exit, 10 s enter).
- Beim Upload: WLAN-Credentials aus `cfg.locations[activeSlot]` (Fallback auf Slot 0).
- Außerhalb beider Geofences → DeepSleep mit `POLL_INTERVAL_SAVE_S` (10 min).
- Speed-Threshold pro Slot für „moving"-Erkennung.

## `config.php`-Integration (B-02)
Beim Boot + alle 24 h + nach Version-Mismatch:
1. Rufe `/api/tracker/config.php` (HMAC).
2. Schreibe `locations[2]` in NVS via `configSave()`.
3. Bei Änderung: Log-Ausgabe, optional LED-Blink zur Quittung.

## Hinweise
- `lastActiveSlot` wird in RTC-RAM gehalten (überlebt DeepSleep).
- Für Privat-Tracker mit nur Slot 0 gesetzt: Slot 1 leer → nur eine Location aktiv.

## Test
1. Tracker mit Home-Location (Slot 1) konfigurieren.
2. Im Bootshaus-Geofence → Slot 0 aktiv, Upload über Club-WLAN.
3. Umzug simuliert: GPS-Fix auf Home-Koordinate → Slot 1 aktiv, Upload über Home-WLAN.
4. Fahrt zwischendurch (außerhalb beider) → Recording läuft weiter, Upload wartet bis Geofence.
