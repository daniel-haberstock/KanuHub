# A-03 · Firmware `button.h/.cpp`

**Modell**: Sonnet
**Abhängigkeiten**: A-01
**Folgeschritte**: A-04, B-11

## Ziel
Entprellter Button-Treiber mit Erkennung von Short-/Long-/Double-Press und EXT0-Wake.

## API
```cpp
enum ButtonEvent {
  BTN_NONE,
  BTN_SHORT,    // <800 ms
  BTN_LONG,     // ≥3000 ms (gemeldet beim Release)
  BTN_DOUBLE    // 2 Short-Press innerhalb 500 ms
};

void          buttonInit();
ButtonEvent   buttonPoll(uint32_t millis);
void          buttonConfigureWake();  // vor esp_deep_sleep_start()
```

## Logik
- Debounce 20 ms (nur stabile Zustandswechsel registrieren).
- Long-Press wird sofort bei Erreichen von 3 s gemeldet (nicht erst beim Release), damit die FSM reagieren kann, bevor der User loslässt.
- Double-Press: wenn auf einen Short-Press innerhalb 500 ms ein weiterer Press folgt, wird `BTN_DOUBLE` statt `BTN_SHORT` emittiert. Erster Short wird zurückgehalten bis das Zeitfenster abgelaufen ist.
- Wake: `esp_sleep_enable_ext0_wakeup(GPIO_NUM_4, 0)` (Low-Level trigger, da Button gegen GND schaltet).

## Pin (aus A-01)
`BTN_PIN=4` in `config.h`. `INPUT_PULLUP`.

## Test
Serial-Monitor-Sketch, der bei jedem Event den Typ loggt; Oszilloskop-Check auf Prell-Flanken.
