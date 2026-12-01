# C-09 · Build-Flags Basic vs. Premium

**Modell**: Sonnet
**Abhängigkeiten**: C-03, C-04, C-06
**Folgeschritte**: —

## Ziel
Eine Firmware-Codebasis, zwei Build-Targets: `basic` (ohne Display/RTC) und `premium`.

## PlatformIO

### `platformio.ini`
```ini
[env]
platform      = espressif32
board         = seeed_xiao_esp32s3
framework     = arduino
monitor_speed = 115200
lib_deps      =
  mikalhart/TinyGPSPlus
  me-no-dev/AsyncTCP
  ottowinter/ESPAsyncWebServer-esphome

[env:basic]
build_flags =
  -D HAS_LED_RGB=1

[env:premium]
build_flags =
  -D HAS_DISPLAY=1
  -D HAS_RTC=1
  -D HAS_IOEXP=1
lib_deps =
  ${env.lib_deps}
  adafruit/RTClib
  zinggjm/GxEPD2
  ricmoo/QRCode
```

## Code-Konventionen
```cpp
#ifdef HAS_DISPLAY
  #include "display.h"
#endif

#ifdef HAS_RTC
  #include "rtc.h"
#endif

#ifdef HAS_IOEXP
  #include "ioexp.h"
#endif

#ifdef HAS_LED_RGB
  #include "led.h"
#else
  // Onboard-LED-Fallback (Premium)
#endif
```

`main.cpp` ruft Premium-Features nur in `#ifdef`-Wrappern auf.

## Binary-Namen
- Basic: `firmware-basic-1.4.0.bin`
- Premium: `firmware-premium-1.4.0.bin`

`firmware.php` liefert abhängig von `tracker.hardware_variant` (neue Spalte, Default `'basic'`) das passende Image.

### DB-Erweiterung
```sql
ALTER TABLE tracker
  ADD COLUMN hardware_variant ENUM('basic','premium') NOT NULL DEFAULT 'basic';
```

## Test
- `pio run -e basic` + `pio run -e premium` kompilieren beide ohne Fehler.
- Basic-Image auf Premium-Hardware: läuft, ignoriert Display (keine Ansteuerung).
- Premium-Image auf Basic-Hardware: Display-Init scheitert, Tracker läuft trotzdem (soft-fail in C-04).
