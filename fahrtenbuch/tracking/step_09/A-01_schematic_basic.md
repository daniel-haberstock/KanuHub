# A-01 · Gesamt-Schaltplan + BOM (Basic-Variante)

**Modell**: Sonnet
**Abhängigkeiten**: keine
**Folgeschritte**: A-02, A-03, A-05

## Ziel
Vollständiger KiCad-Schaltplan des Basic-Trackers: **MCU + Stromversorgung/Lade +
Akku-Messung + USB-Sense + GPS-Modul + Button + RGB-Status-LED (Common Anode).**
Das bisherige Step 01 hat nur die Teilaspekte (ADC-Divider, VBUS-Sense) gezeigt —
hier wird daraus ein konsolidierter, fertigungsreifer Schaltplan.

## Blöcke & Pinning

### 1) MCU — XIAO ESP32-S3
Zentrale Platine. Bootloader über USB-C, 3V3-Regler on-board.

### 2) Stromversorgung / Laden
- **LiPo 3,7 V / ≥1000 mAh** mit JST-PH-2-Buchse.
- **Laderegler TP4056** (oder MCP73831) mit Schutzbeschaltung (DW01 + Dual-MOSFET) —
  Standard-Modulbestückung. Lade-LED optional.
- Eingang USB-C 5 V → TP4056 → Akku → XIAO-BAT-Pin.

### 3) Akku-Spannungs-Messung (aus Step 01 übernommen)
- **2×100 kΩ** Spannungsteiler: BAT+ → R1 → **GPIO1 (D0)** → R2 → GND.
- Ergibt Halbierung; ESP32-ADC-Referenz 3,3 V → max. 6,6 V messbar.
- Optional **100 nF** nach GND am ADC-Pin zur Glättung.
- **100 kΩ-Pull-down** bei jedem Reset-Puls vernachlässigbar, Quiescent ~21 µA.

### 4) USB/VBUS-Sense (aus Step 01 übernommen)
- Vom 5 V-Pad des USB-C-Connectors:
  5V → 2×100 kΩ-Divider → **GPIO2 (D1)** → GND.
- Schwellwert in Firmware: ≥1,5 V = USB angesteckt (`charging=true`).

### 5) GPS-Modul — ATGM336H (aus Step 01 übernommen)
- **UART @ 9600 baud**.
- XIAO **GPIO44 (D7, TX)** → ATGM336H RXD
- XIAO **GPIO43 (D6, RX)** ← ATGM336H TXD
- VCC 3V3 (eigener Abblock-Kondensator 10 µF + 100 nF), GND gemeinsam.
- Aktive Patch-Antenne via U.FL/SMA; **Bias-T** falls Antenne separate Spannung braucht.
- Optional: ATGM336H-PPS-Pin nicht verwendet (spart Pin).

### 6) Button — NEU
- Taster **PTS645SL** zwischen **GPIO4 (D3)** und GND.
- Interner Pull-up, Debounce in SW (A-03).
- GPIO4 ist **EXT0-Wake**-fähig → Wake-on-Press aus DeepSleep.
- ESD-Schutz: optional 100 nF gegen GND am Pin, TVS (SP0503) in exponierten Gehäusen.

### 7) RGB-LED Common Anode — NEU
- Anode (Pin 2 der 4-Pin-LED) → 3V3.
- Kathoden:
  - R → 220 Ω → **GPIO7 (D8)**
  - G → 150 Ω → **GPIO8 (D9)**
  - B → 150 Ω → **GPIO9 (D10)**
- PWM via LEDC (A-02), active LOW. Stromverbrauch gesamt ≤ 25 mA.

## Pin-Übersicht

| GPIO (XIAO-Label) | Funktion         | Richtung |
|-------------------|------------------|----------|
| GPIO1  (D0)       | BAT-ADC          | Analog-In |
| GPIO2  (D1)       | VBUS-Sense       | Analog-In |
| GPIO4  (D3)       | Button + EXT0-Wake | Digital-In (PU) |
| GPIO7  (D8)       | LED R (PWM)      | Out, active-LOW |
| GPIO8  (D9)       | LED G (PWM)      | Out, active-LOW |
| GPIO9  (D10)      | LED B (PWM)      | Out, active-LOW |
| GPIO43 (D6)       | GPS RX (UART1)   | In |
| GPIO44 (D7)       | GPS TX (UART1)   | Out |
| **frei**          | D2 (GPIO3), D4 (GPIO5), D5 (GPIO6) | für Teil C reserviert |

## Deliverables
- `hardware/basic/schematic.kicad_sch` (+ PDF-Export)
- `hardware/basic/BOM.csv`
- `hardware/basic/wiring_notes.md` — Kabellängen, Antennen-Platzierung, Gehäuse-Hinweis

## BOM (Kernteile)
| Qty | Bauteil                              | Ref  |
|-----|--------------------------------------|------|
| 1   | XIAO ESP32-S3                        | U1   |
| 1   | GPS ATGM336H + aktive Patch-Antenne  | U2   |
| 1   | TP4056-Lademodul mit Schutz          | U3   |
| 1   | LiPo 3,7 V ≥1000 mAh, JST-PH-2       | BT1  |
| 1   | Taster PTS645SL                      | SW1  |
| 1   | RGB-LED 5 mm Common Anode            | D1   |
| 1   | Widerstand 220 Ω (1 %)               | R1   |
| 2   | Widerstand 150 Ω (1 %)               | R2, R3 |
| 4   | Widerstand 100 kΩ (1 %)              | R4–R7 |
| 1   | 100 nF Abblock am ADC-Pin            | C1   |
| 1   | 10 µF + 100 nF an GPS-VCC            | C2, C3 |
| 1   | JST-PH-2-Buchse                      | J1   |
| 1   | USB-C-Buchse (auf XIAO enthalten)    | –    |

## Prüfliste vor PCB-Freigabe
1. Alle GND-Netze zusammengeführt, Stern-Punkt am Akku.
2. GPS-Antennenleitung kurz und abseits von digitalen Signalen.
3. ADC-Divider-Werte verifizieren (Multimeter vs. ESP-Messung, Kalibrierungstabelle aus Step 01 reused).
4. Button- und USB-Sense-ESD-Check (optional TVS).
5. LED-Strom gemessen ≤ 25 mA bei Weiß-Mischung.

## Abschluss
Review durch User + KiCad-ERC ohne Errors → Freigabe für Firmware-Steps A-02/A-03.
