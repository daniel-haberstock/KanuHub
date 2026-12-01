# C-05 · Firmware `ioexp.h/.cpp` (MCP23008-Treiber)

**Modell**: Sonnet
**Abhängigkeiten**: C-01
**Folgeschritte**: C-04

## Ziel
Minimaler I²C-Treiber für den MCP23008, der die Pins RST und BUSY des E-Papers bedient.

## Register (MCP23008)
| Addr | Name  | Zweck                  |
|------|-------|------------------------|
| 0x00 | IODIR | Richtung (1=In, 0=Out) |
| 0x06 | GPPU  | Pull-up enable         |
| 0x09 | GPIO  | Lesen/Schreiben        |

## API
```cpp
#define IOEXP_DISP_RST  0    // P0
#define IOEXP_DISP_BUSY 1    // P1

bool ioexpInit(uint8_t i2cAddr = 0x20);
void ioexpWrite(uint8_t pin, bool high);
bool ioexpRead(uint8_t pin);
void ioexpDispReset();        // P0: LOW 10ms, HIGH, warte bis BUSY=LOW
bool ioexpDispWaitBusy(uint32_t timeoutMs = 20000);
```

## Init-Sequenz
```cpp
IODIR: 0b11111110   // P0 out, P1..P7 in
GPPU:  0b11111110   // Pull-ups auf Inputs (BUSY robust)
GPIO:  0b00000001   // RST=HIGH (Display aktiv)
```

## Integration mit GxEPD2
GxEPD2 erwartet direkt GPIO-Nummern für RST/BUSY. Wir leiten das über **Callback-Hooks** um:
- Eigene Subklasse von `GxEPD2_213c_Z98c` oder Patch, der `digitalWrite(RST,…)` und
  `digitalRead(BUSY)` durch `ioexpWrite` / `ioexpRead` ersetzt.
- Einfacher Weg: GxEPD2 mit Pseudo-Pin-Nummern (`-1`) initialisieren und Reset/Busy
  selbst vor/nach jedem Kommando in `displayFull()` triggern.

## Test
- Scope an P0: nach `ioexpDispReset()` sieht man LOW-Puls 10 ms, dann HIGH.
- `ioexpRead(P1)` liefert HIGH (default), nach Display-Kommando BUSY-Zyklus sichtbar.
