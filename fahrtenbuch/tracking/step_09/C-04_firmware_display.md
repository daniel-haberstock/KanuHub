# C-04 · Firmware `display.h/.cpp`

**Modell**: Opus
**Abhängigkeiten**: B-10, C-01, C-05
**Folgeschritte**: C-06, C-07

## Ziel
E-Paper-Ansteuerung mit sparsamer Refresh-Strategie und Layout für Status + Stats + QR-Code.

## Library
`GxEPD2` (Jean-Marc Zingg). Modell `GxEPD2_213c_Z98c` (Waveshare 2.13" b/w/r V3, 212×104, IL0373).

## API
```cpp
enum DisplayMode { DISP_WAIT, DISP_RECORDING, DISP_UPLOADING, DISP_ERROR, DISP_SLEEP };

struct DisplayStats {
  uint32_t distance_m;
  uint32_t duration_s;
  float    avg_kmh;
  float    max_kmh;
  uint8_t  battery_pct;
  bool     wifi_ok;
  int      active_slot;      // aus B-10
  uint32_t trip_id;          // für QR, 0 wenn device-session
  char     error_text[48];
};

bool displayInit();
void displayFull(DisplayMode mode, const DisplayStats& s);
void displayPartial(const DisplayStats& s);   // nur Stats-Bereich
void displaySleep();
```

## Layout (212×104)

```
┌────────────────────────────────────────────────┐
│ Kanuhub · Fahrt 1234     [87%]  [WLAN✓]  [Home]   │
│                                                │
│ Status: RECORDING                              │
│ Distanz: 3.42 km      Zeit: 0:42:15            │
│ ⌀ 4.9 km/h            v_max 7.1 km/h           │
│                                                │
│        ████ QR-Code ████                       │
└────────────────────────────────────────────────┘
```

- Rot als Akzentfarbe für:
  - „REC"-Punkt in Status-Zeile
  - Batterie-Badge wenn <20 %
  - Fehler-Text
- Fonts: Adafruit-GFX Bold 9pt für Titel, regular 7pt für Stats.
- Active-Slot-Label aus `config.locations[active_slot].label`.

## Refresh-Strategie (Lebensdauer-Schutz)
- **Full-Refresh** (ganzes Panel, ~15 s): nur bei State-Transitions und Fehler.
  Target ≤20 Full-Refreshes/Tag.
- **Partial-Refresh** (nur Stats-Bereich, ~2 s): alle 60 s in RECORDING. IL0373
  erlaubt Partial nur in S/W-Bereich → rote Elemente werden beim Partial nicht
  aktualisiert (bewusst: rote Badges wechseln bei State-Transition per Full).
- `cfg.refresh_counter` (aus B-09) bei jedem Full +1. Bei >10.000 → Warnung per
  Admin-Mail (optional für später).
- Vor DeepSleep: `displaySleep()` → Panel schlafen legen (IL0373 Deep-Sleep-Cmd).

## QR-Code
- Aus C-07: Encodiert `https://fahrtenbuch.example.org/api/fahrt/view.php?id={trip_id}`.
- Wenn `trip_id == 0` (Device-Session) → QR zeigt stattdessen URL zur Claim-Seite oder entfällt.

## Test
- State-Transitions: IDLE → RECORDING → UPLOADING → IDLE, jedes Mal Full-Refresh, Inhalt korrekt.
- 10 min Partial alle 60 s → Stats aktualisieren sich, Rot bleibt unverändert.
- Contrast/Lesbarkeit in direkter Sonne geprüft.
