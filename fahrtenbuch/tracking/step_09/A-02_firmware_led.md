# A-02 · Firmware `led.h/.cpp`

**Modell**: Sonnet
**Abhängigkeiten**: A-01
**Folgeschritte**: A-04

## Ziel
LEDC-PWM-Treiber mit non-blocking Blink-Scheduler für die Common-Anode-RGB-LED.

## API
```cpp
enum LedMode {
  LED_OFF,
  LED_ORANGE_SOLID,       // Warte auf Start
  LED_ORANGE_BLINK_SLOW,  // 2 Hz — kein GPS-Fix
  LED_ORANGE_BLINK_FAST,  // 5 Hz — Upload läuft
  LED_GREEN_SOLID,        // Gestartet
  LED_RED_SOLID,          // Fehler
  LED_RED_BLINK           // 1 Hz — Akku kritisch
};

void ledInit();
void ledSetMode(LedMode mode);
void ledTick(uint32_t millis);   // aus loop() aufrufen
```

## Hinweise
- Common Anode → LEDC-Duty invertiert (3V3 − PWM).
- Orange via Mischung R=255, G=128, B=0.
- Blink-State (on/off) aus `millis() / halfPeriod` berechnen, keine `delay()`.
- LEDC-Frequenz 5 kHz, 8-bit Auflösung reicht.

## Pins (aus A-01)
`LED_R_PIN=7, LED_G_PIN=8, LED_B_PIN=9` in `config.h`.

## Test
Alle 7 Modi in Demo-Sketch zyklisch durchschalten, visuell am Steckbrett prüfen.
