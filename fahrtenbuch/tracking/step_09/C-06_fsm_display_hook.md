# C-06 · FSM-Hook für Display-Refresh

**Modell**: Opus
**Abhängigkeiten**: C-04, B-10
**Folgeschritte**: C-08

## Ziel
Display-Refreshes an die FSM-Events in `main.cpp` koppeln — kein Spammen, aber immer aktuell.

## Integration

```cpp
FsmState prevState = IDLE;
uint32_t lastPartial = 0;

void loop() {
  // … existing FSM …

  if (state != prevState) {
    DisplayStats s = collectStats();
    DisplayMode  m = mapStateToDisplayMode(state);
    displayFull(m, s);
    cfg.refresh_counter++;
    configSave(cfg);
    prevState = state;
  }

  if (state == RECORDING && millis() - lastPartial > 60000) {
    displayPartial(collectStats());
    lastPartial = millis();
  }

  if (enteringDeepSleep()) {
    displaySleep();
  }
}

DisplayMode mapStateToDisplayMode(FsmState s) {
  switch (s) {
    case IDLE:
    case ARMED:     return DISP_WAIT;
    case RECORDING: return DISP_RECORDING;
    case UPLOADING: return DISP_UPLOADING;
    case ERROR:     return DISP_ERROR;
    default:        return DISP_SLEEP;
  }
}
```

## collectStats()
Liest aus:
- `power.lastRead` → Batterie
- `wifi.connected()` → WLAN-Flag
- `activeSlot` (B-10) → Slot-Label
- `currentSession.distance/duration/avg/max` → Stats
- `currentSession.trip_id` → für QR

## Fehlerpfad
Bei Display-I²C-Fehler in `displayFull()` → Log + weitermachen (Tracker-Funktion nicht blockieren).

## Build-Flag
Der gesamte Block in `#ifdef HAS_DISPLAY`-Wrapper (C-09).

## Test
- State-Wechsel 10×: Refresh-Counter steigt um 10, Inhalte korrekt.
- Lange RECORDING-Phase: Partials alle 60 s, keine Full-Refreshes dazwischen.
- DeepSleep-Entry: Panel geht in Sleep, Bild bleibt sichtbar (E-Paper-Eigenschaft).
