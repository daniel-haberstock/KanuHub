# Hardware – Basic Tracker

Verbindliche Hardware-Referenz für die **Basic-Variante** des Kanuhub-Trackers.

| Datei              | Zweck                                                  |
|--------------------|--------------------------------------------------------|
| `schematic.txt`    | ASCII-Schaltplan + Netliste (Master-Referenz)          |
| `BOM.csv`          | Stückliste inkl. Lieferantenrefs                       |
| `wiring_notes.md`  | Montage, Prüfprotokoll, typische Fehler                |
| `kicad/`           | KiCad-Projekt-Skelett + importierbare Netliste `basic.net` |
| `kicad/README.md`  | Import-Anleitung (Netlist → pcbnew)                   |
| `schematic.pdf`    *(TODO)* | KiCad-PDF-Export nach Zeichnen des Schematic |

## Status

- [x] ASCII-Schaltplan & Netliste (`schematic.txt`)
- [x] BOM (`BOM.csv`)
- [x] Montage-Notizen (`wiring_notes.md`)
- [x] KiCad-Netliste exportiert (`kicad/basic.net`)
- [x] KiCad-Projekt-Skelett (`kicad/basic.kicad_pro`, `kicad/basic.kicad_pcb`)
- [ ] KiCad-Schematic zeichnen (`kicad/basic.kicad_sch`) — im KiCad-GUI
- [ ] ERC-Check clean
- [ ] PDF-Export
- [ ] Erstaufbau am Steckbrett verifiziert (Prüfprotokoll in `wiring_notes.md`)

## Hinweis zur KiCad-Datei

Das Zeichnen der `.kicad_sch` erfolgt im KiCad-GUI – die Netliste in
`schematic.txt` ist die verbindliche Vorgabe. Bitte nach dem Zeichnen:

1. ERC ohne Errors.
2. PDF-Export als `schematic.pdf`.
3. Commit mit Referenz zu Step A-01.

## Firmware-Pinning

Verbindlich dokumentiert in
[`fahrtenbuch_bootshaus/firmware/src/config.h`](../../firmware/src/config.h).
Änderungen am Pinning **immer** dort und hier synchron halten.

## Zugehöriger Planungsschritt

[`tracking/step_09/A-01_schematic_basic.md`](../../tracking/step_09/A-01_schematic_basic.md)
