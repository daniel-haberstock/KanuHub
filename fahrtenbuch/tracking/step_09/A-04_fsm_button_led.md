# A-04 · FSM-Integration Button + LED

**Modell**: Opus
**Abhängigkeiten**: A-02, A-03
**Folgeschritte**: A-05, B-11

## Ziel
Button-Events und LED-Zustände in die bestehende State-Machine in `firmware/main.cpp` integrieren.

## Event-Mapping
| Event       | State       | Aktion                                           |
|-------------|-------------|--------------------------------------------------|
| BTN_SHORT   | IDLE/ARMED  | → RECORDING (neue Session starten)               |
| BTN_SHORT   | RECORDING   | → UPLOADING (Session beenden, Upload triggern)   |
| BTN_SHORT   | UPLOADING   | ignorieren                                       |
| BTN_LONG    | beliebig    | abort → force upload → DeepSleep                 |
| BTN_DOUBLE  | IDLE/ARMED  | WiFi-Sync-Versuch (force `/heartbeat` + config)  |

## LED-Mapping
```cpp
LedMode ledForState(FsmState s, bool gpsFix, bool battCrit) {
  if (battCrit)           return LED_RED_BLINK;     // Override
  switch (s) {
    case IDLE:
    case ARMED:           return gpsFix ? LED_ORANGE_SOLID : LED_ORANGE_BLINK_SLOW;
    case RECORDING:       return LED_GREEN_SOLID;
    case UPLOADING:       return LED_ORANGE_BLINK_FAST;
    case ERROR:           return LED_RED_SOLID;
    default:              return LED_OFF;
  }
}
```

## Integration in loop()
```cpp
ButtonEvent e = buttonPoll(now);
if (e != BTN_NONE) handleButtonEvent(e);
ledSetMode(ledForState(state, gpsHasFix(), batteryCritical()));
ledTick(now);
```

## Koppelpunkt zu B-11
Der Button-initiierte Übergang IDLE→RECORDING erzeugt eine **lokale** Session.
Ob diese als Device-Session an den Server meldet, entscheidet B-11 (Privat-Tracker-Flow).
Für Step A-04 reicht die lokale Aufnahme mit bestehendem Assignment-Mechanismus.

## Test
- Short-Press im IDLE: RECORDING startet, LED wird grün.
- Short-Press im RECORDING: UPLOAD läuft, LED blinkt orange schnell.
- Long-Press im RECORDING: Session wird gespeichert, Gerät geht in DeepSleep.
- Akku <BAT_CRIT_MV: LED blinkt rot, unabhängig vom State.
