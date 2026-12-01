# KiCad-Projekt – Basic Tracker

Importierbare Vorlage für KiCad 7/8. Hauptartefakt ist die Netliste
[`basic.net`](basic.net), die direkt in `pcbnew` (PCB-Editor) geladen werden kann.

## Inhalt

| Datei                | Zweck                                                        |
|----------------------|--------------------------------------------------------------|
| `basic.net`          | Netliste im KiCad-s-expression-Format (Version "E") – enthält alle Bauteile, Footprints und Netz-Verbindungen aus `schematic.txt` |
| `basic.kicad_pro`    | KiCad-Projektdatei (Design-Regeln, Netzklassen)              |
| `basic.kicad_pcb`    | Leeres Board-File – Einstiegspunkt für Layout                |

## Import-Workflow

### Variante A — Nur PCB-Layout (schnell)
1. KiCad starten, Projekt `basic.kicad_pro` öffnen.
2. `basic.kicad_pcb` öffnen (PCB-Editor).
3. Menü **File → Import → Netlist …** → `basic.net` auswählen.
4. Dialog: „Update PCB" bestätigen. KiCad platziert alle Footprints am Ursprung.
5. Footprints manuell anordnen, Leiterbahnen routen.
6. ERC/DRC laufen lassen, Gerber exportieren.

### Variante B — Mit Schaltplan (empfohlen)
Die Netliste enthält kein Schematic-Grafik-Layout. Um einen sauberen Schaltplan
mit Symbolen, Wires und ERC zu bekommen:

1. In KiCad neues Schematic `basic.kicad_sch` anlegen.
2. Bauteile anhand [`../schematic.txt`](../schematic.txt) Abschnitt 2 (Netliste)
   platzieren – Referenzen/Werte aus `basic.net` übernehmen.
3. Mit **Annotate → keep existing annotations** den Ref-Designatoren aus der
   Netliste treu bleiben.
4. **Tools → Update PCB from Schematic** – überschreibt `basic.kicad_pcb`.

## Symbol- und Footprint-Hinweise

| Ref    | Symbol (Lib:Part)              | Footprint                                             |
|--------|--------------------------------|-------------------------------------------------------|
| U1     | *custom* XIAO ESP32-S3 Plus    | `Module:Seeed_Studio_XIAO_SMD` oder eigenes           |
| U2     | `Connector:Conn_01x06_Male`    | `Connector_PinHeader_2.54mm:PinHeader_1x06_P2.54mm_Vertical` |
| U3     | *custom* TP4056-Modul          | `Connector_PinHeader_2.54mm:PinHeader_1x04_P2.54mm_Vertical` |
| BT1/J1 | `Connector:Conn_01x02_Male`    | `Connector_JST:JST_PH_S2B-PH-K_1x02_P2.00mm_Horizontal` |
| J2     | `Connector:Conn_Coaxial`       | `Connector_Coaxial:U.FL_Molex_MCRF_73412-0110_Vertical` |
| SW1    | `Switch:SW_Push`               | `Button_Switch_THT:SW_PUSH_6mm_H5mm`                  |
| D1     | `Device:LED_RGBA` (oder custom)| `LED_THT:LED_D5.0mm-4_RGB_Wide_Pins`                  |
| R1–R7  | `Device:R`                     | `Resistor_SMD:R_0603_1608Metric`                      |
| C1/C3/C4 | `Device:C`                   | `Capacitor_SMD:C_0603_1608Metric`                     |
| C2     | `Device:C`                     | `Capacitor_SMD:C_0805_2012Metric`                     |

Für das XIAO ESP32-S3 Plus gibt es in KiCad keine Standard-Library. Empfehlung:
- Seeed-Library klonen: https://github.com/Seeed-Studio/OPL_Kicad_Library
- Oder eigenes Symbol mit Pin-Map anhand [`../schematic.txt`](../schematic.txt) Abschnitt 4 erstellen.

Für TP4056-Modul und ATGM336H genügt ein 4- bzw. 6-Pin-Header-Symbol — die
Module werden per Kabel oder Board-zu-Board angebunden.

## Netz-Referenz

| Netz         | Zweck                                    |
|--------------|------------------------------------------|
| `+3V3`       | Logik-Versorgung (XIAO 3V3-Out, GPS, LED-Anode) |
| `GND`        | Masse (Stern am Akku-Minus)              |
| `+BAT`       | Akku-Spannung (3,0–4,2 V)                |
| `+VBUS_5V`   | USB-Eingang                              |
| `BAT_ADC`    | Divider-Mittelabgriff → GPIO1            |
| `VBUS_SENSE` | Divider-Mittelabgriff → GPIO2            |
| `BTN`        | Taster → GPIO4                           |
| `LED_R/G/B`  | GPIO7/8/9 → Vorwiderstände               |
| `LED_x_K`    | Kathoden der RGB-LED                     |
| `GPS_RX/TX`  | UART zum ATGM336H                        |
| `GPS_ANT`    | HF-Antenne                               |

## Hinweise

- Pin-Nummern im Netlist folgen **GPIO-Nummern** des XIAO ESP32-S3 Plus
  (nicht den D0/D2/D3… XIAO-Labels). Beim eigenen Symbol-Zeichnen entsprechend
  mappen.
- `C4` ist Default-`DNP` (Do-Not-Populate) — nur bestücken, wenn Button stark
  ESD-exponiert verbaut wird.
- `libparts`-Sektion in der Netliste ist leer gelassen — pcbnew braucht sie
  nicht zum Importieren von Footprints. Falls Warnings auftauchen: unkritisch.

## Bekannte Limitierungen

- Die Netliste enthält **kein** Schematic-Grafik-Layout (keine Positionen,
  Wires, Labels als Grafik). Sie dient als **Bauteil- und Verdrahtungs-
  Wahrheit**.
- `.kicad_pcb` ist leer und muss durch den Netlist-Import befüllt werden.
- Keine 3D-Modelle zugewiesen – nachträglich in KiCad pro Footprint setzen.

## Zugehöriger Planungsschritt

[`tracking/step_09/A-01_schematic_basic.md`](../../../tracking/step_09/A-01_schematic_basic.md)
