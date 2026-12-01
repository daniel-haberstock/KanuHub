# C-02 · BOM Premium

**Modell**: Sonnet
**Abhängigkeiten**: C-01
**Folgeschritte**: —

## Deliverables
`hardware/premium/BOM.csv`

## Stückliste
| Qty | Bauteil                                                | Lieferant / Refnr.          |
|-----|--------------------------------------------------------|-----------------------------|
| 1   | XIAO ESP32-S3                                          | Seeed Studio                |
| 1   | GPS ATGM336H + aktive Patch-Antenne                    | wie Basic                   |
| 1   | TP4056-Lademodul mit Schutz                            | wie Basic                   |
| 1   | LiPo 3,7 V ≥1500 mAh, JST-PH-2                         | größerer Akku empfohlen     |
| 1   | Taster PTS645SL                                        |                             |
| 1   | **E-Paper Waveshare 2.13" b/w/r**                      | **Reichelt 253953**         |
| 1   | **RTC DS3231SN** (SOIC-16)                             | z. B. Reichelt RTC DS3231 SN|
| 1   | **Knopfzellenhalter CR2032** + Zelle                   |                             |
| 1   | **MCP23008-E/SO** (I²C-I/O-Expander)                   |                             |
| 2   | 10 kΩ Pull-ups I²C (1 %)                               |                             |
| 2   | 100 nF Abblock (RTC, MCP23008)                         |                             |
| 1   | 10 µF Abblock nah am E-Paper                           |                             |
| 4   | 100 kΩ (ADC- und VBUS-Divider, wie Basic)              |                             |
| 1   | 100 nF Abblock ADC                                     |                             |
| 1   | 10 µF + 100 nF GPS-VCC                                 |                             |
| 1   | JST-PH-2-Buchse                                        |                             |

## Kostenschätzung
- Premium-Aufpreis ggü. Basic: ca. **+35 €** Materialpreis (Display ~25 €, RTC ~3 €, MCP ~1,50 €, Kleinmaterial ~5 €).

## Hinweise
- Display hat **24-Pin-FPC-Kabel** → dünnes ZIF-Connector-Footprint auf PCB.
- Backup-Batterie optional als zweite Variante ohne Halter (SMD-CR1220) für kompakte Gehäuse.
