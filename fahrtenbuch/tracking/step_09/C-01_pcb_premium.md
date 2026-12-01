# C-01 · PCB-Redesign Premium-Variante

**Modell**: Sonnet
**Abhängigkeiten**: A-01 (Basic als Basis)
**Folgeschritte**: C-02, C-04, C-05

## Ziel
Vollständiger KiCad-Schaltplan der Premium-Variante: Basic-Plattform + RTC DS3231 + 2,13"-3-Farben-E-Paper + MCP23008 I/O-Expander.

## Pin-Belegung (XIAO ESP32-S3)
| GPIO | Funktion                              |
|------|---------------------------------------|
| 1    | BAT-ADC (unverändert)                 |
| 2    | VBUS-Sense (unverändert)              |
| 4    | Button (unverändert, EXT0-Wake)       |
| 43/44| GPS UART (unverändert)                |
| 5    | **I²C SDA** → RTC + MCP23008          |
| 6    | **I²C SCL** → RTC + MCP23008          |
| 7    | **SPI SCK** → Display                 |
| 8    | **SPI CS**  → Display                 |
| 9    | **SPI MOSI**→ Display                 |
| 3    | **Display DC**                        |
| 21   | Onboard-LED (ersetzt externe RGB-LED) |

**Hinweis**: die externe 4-Pin-RGB-LED aus Basic entfällt in Premium. Status via Display + onboard User-LED für kritische Zustände (rot blinkend bei Akku-kritisch, orange blinkend bei Upload).

## Neue Blöcke

### RTC (DS3231)
- I²C-Adresse `0x68`.
- CR2032-Knopfzellenhalter für Backup.
- 10 kΩ-Pull-ups an SDA/SCL zu 3V3 (geteilt mit MCP23008).
- SQW unbeschaltet (keine Wake-Nutzung in V1).

### MCP23008
- I²C-Adresse `0x20` (A0/A1/A2 = GND).
- P0 → Display RST
- P1 → Display BUSY (Input mit Pull-up)
- P2–P7 frei (auf Header herausgeführt für Erweiterung)
- 100 nF Abblock.

### E-Paper 2,13" b/w/r (Reichelt 253953)
- 24-Pin-FPC-Connector. Beschaltung laut Waveshare-Datasheet.
- Eigener 3V3-Abblock 10 µF nah am Display (Inrush beim Refresh).
- DIN → GPIO9, CLK → GPIO7, CS → GPIO8, DC → GPIO3, RST → MCP-P0, BUSY → MCP-P1.
- Display-Stromaufnahme: <1 µA idle, ~15 mA während Refresh.

## Mechanik / Gehäuse
- Displayfenster im Gehäuse (Fresnel-frei, plane Sicht).
- Button bleibt erreichbar (seitlich).
- Knopfzelle zugänglich (Wartungsklappe).

## Deliverables
- `hardware/premium/schematic.kicad_sch` + PDF.
- `hardware/premium/layout.kicad_pcb` (2-Layer, gleicher Formfaktor wenn möglich).
- `hardware/premium/wiring_notes.md`.

## Review
ERC/DRC clean, Pin-Konflikte dokumentiert, Premium-Bauform mit Basic vergleichbar (Stromverbrauch im Sleep trotz Zusatz-ICs ≤ 100 µA — siehe C-08 Test).
