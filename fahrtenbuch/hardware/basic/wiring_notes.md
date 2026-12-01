# Wiring Notes – Basic Tracker

Begleit-Dokument zu `schematic.txt` und `BOM.csv`. Enthält Montagehinweise,
Kabellängen-Empfehlungen und Prüfprotokoll für den Erstaufbau.

## Aufbau-Reihenfolge

1. **XIAO ESP32-S3 Plus testen**: USB-C anstecken, LED blinkt, Serial Monitor
   zeigt Bootloader-Ausgaben. Firmware von `fahrtenbuch_bootshaus/firmware`
   flashen (PlatformIO env `basic`, siehe Step C-09).
2. **Akku-Spannungsteiler** (R4/R5 + C1) direkt an die Unterseite des XIAO
   löten (BAT+ → R4 → D0 → R5 → GND). Schrumpfschlauch über R4/R5.
3. **VBUS-Teiler** (R6/R7) an das 5V-Pad des XIAO, Mittelabgriff an D2 (GPIO2).
4. **GPS-Modul** mit Patch-Antenne über U.FL/SMA verbinden. UART-Leitungen
   gekreuzt: XIAO-TX (GPIO44) → GPS-RX, XIAO-RX (GPIO43) → GPS-TX. C2/C3 nahe
   am GPS-VCC.
5. **Button** zwischen GPIO4 und GND. Interner Pull-up genügt – kein
   externer Widerstand.
6. **RGB-LED (Common Anode!)**: Anode an 3V3, Kathoden über R1/R2/R3 an
   GPIO7/8/9. Prüfen mit Multimeter im Dioden-Modus: Anode ist der längste
   Pin bzw. Pin 2 (Hersteller-Datenblatt konsultieren).
7. **Akku über JST-PH-2 anstecken**, USB-C ziehen – Gerät muss ohne USB laufen
   (Akkubetrieb-Test).

## Kabellängen

| Leitung         | Max. Länge | Bemerkung                                   |
|-----------------|------------|---------------------------------------------|
| GPS UART        | 10 cm      | bei >15 cm: geschirmte Leitung verwenden    |
| GPS-Antenne U.FL| 10 cm      | Werkslänge, nicht verlängern ohne Bias-T    |
| Akku-JST        | 5–15 cm    | kurz halten, Twisted-Pair                   |
| LED / Button    | 15 cm      | keine parallele Verlegung zu UART           |
| VBUS/ADC        | direkt SMD | kein Draht                                   |

## Prüfprotokoll Erstinbetriebnahme

| # | Test                                  | Erwartet                    | OK |
|---|---------------------------------------|-----------------------------|----|
| 1 | USB-C dran, Serial öffnen             | Boot-Log, `FW_VERSION_STR`  | ☐  |
| 2 | Batterie gemessen (Multimeter)        | 3,7–4,2 V                   | ☐  |
| 3 | Firmware-Log `battery_mv`             | Abweichung <50 mV vs. DMM   | ☐  |
| 4 | USB abziehen, Akku bleibt dran        | Gerät läuft weiter          | ☐  |
| 5 | USB dran, `charging` im Log           | `true`                      | ☐  |
| 6 | GPS-Fix im Freien                     | `gps.valid=true` <60 s      | ☐  |
| 7 | Button-Press in Demo-Sketch           | Event „SHORT" im Log        | ☐  |
| 8 | LED-Demo zyklisch alle 7 Modi         | visuell korrekt             | ☐  |
| 9 | DeepSleep + Button → Wake             | Bootzeit <1,5 s             | ☐  |
| 10| Stromverbrauch DeepSleep              | <200 µA (ohne GPS)          | ☐  |

## Typische Fehler

- **LED leuchtet dauerhaft alle Farben**: Common Anode vs. Cathode verwechselt.
  → LED drehen / anderes Bauteil verwenden.
- **Akku-Wert immer 0 oder 4095**: Divider falsch herum, oder Kabel an falschem
  Pad (BAT- statt BAT+).
- **VBUS_SENSE immer HIGH**: R7 vergessen oder offen, ADC schwimmt.
- **GPS sieht keine Satelliten**: Antenne im Gehäuse abgeschirmt, Leitung zu
  lang, oder RX/TX vertauscht.
- **Button löst mehrfach aus**: Debounce-Konstante in Firmware zu klein
  (Default 20 ms – meist ausreichend).

## Gehäuse / Einbau

- **LED**: am Gehäuserand sichtbar, gerne über 3 mm Lichtleiter.
- **Button**: seitlich, gut erreichbar, aber ohne versehentliches Auslösen im
  Transport – entweder versenkt oder unter Membran.
- **USB-C**: seitliche Öffnung mit Gummilippe (IP54).
- **Antenne**: oben, im offenen Himmel; Metalldach über dem Tracker
  vermeiden.
- **Akku**: steckbar über JST-PH-2 (Wartungsklappe).

## KiCad-Workflow (wenn Schematic zeichnen)

1. Projekt anlegen: `hardware/basic/basic.kicad_pro`.
2. Symbole: XIAO ESP32-S3 Plus (aus Seeed-Library oder generisches Modul),
   ATGM336H (generischer Header), Standard-Bauteile R/C/LED/Switch.
3. Netzlabels exakt wie in `schematic.txt` Abschnitt 2.
4. ERC laufen lassen → keine Errors. Warnings nur bei unbenutzten Power-Pins
   tolerieren.
5. PDF-Export als `schematic.pdf` neben dieser Datei ablegen.
6. Netlist-Export als `basic.net` (optional, für PCB-Layout).

## Abschluss

Wenn die 10 Punkte im Prüfprotokoll alle ✅ sind und die KiCad-ERC clean ist,
ist Schritt A-01 abgeschlossen. Dann A-02 (LED-Treiber) und A-03
(Button-Treiber) in Angriff nehmen.
