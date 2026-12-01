# C-08 · Prototyp-Tests Premium

**Modell**: Sonnet
**Abhängigkeiten**: C-06
**Folgeschritte**: —

## Testprotokoll
1. **Refresh-Budget**: 24 h Normalbetrieb → `refresh_counter`-Delta ≤20. Protokoll.
2. **DeepSleep-Strom**: Multimeter in Akkuleitung, DeepSleep aktiv → **<100 µA** gesamt (ESP + RTC + MCP + Display-Sleep). Zielwert lt. Plan.
3. **RTC-Drift**: Knopfzelle raus für 5 min, dann zurück → Drift ≤2 s. 48 h Laufzeit mit Backup → Drift <5 s.
4. **Display-Lesbarkeit**: direkt in Sonne / Dämmerung / Kunstlicht → QR scannbar, Text lesbar.
5. **Full-Refresh-Zeit**: mit Stoppuhr → <18 s, sonst Panel-/Treiberproblem.
6. **Partial-Refresh-Zeit**: <3 s.
7. **QR-Scan-Test**: 5 verschiedene Handy-Modelle scannen den Code → alle öffnen Track-Viewer.
8. **Temperatur**: -5 °C und +40 °C Stresstest (Tiefkühlfach/heißes Auto) → Display reagiert nach Datenblatt-Grenzen.

## Deliverable
`tracking/step_09/C-08_results.md` mit Messwerten, Fotos, Oszilloskop-Screenshots.

## Abschlusskriterien
- Alle 8 Tests ✅.
- Stromaufnahme im Ruhe <100 µA.
- Keine Panel-Artefakte nach 1.000 Partial-Refreshes (Beschleunigungstest per Loop-Sketch).
