# A-05 · Steckbrett-Tests Basic

**Modell**: Sonnet
**Abhängigkeiten**: A-04
**Folgeschritte**: C-03

## Ziel
Funktionsnachweis aller Button- und LED-Zustände am Hardware-Prototyp.

## Testplan
1. **LED-Matrix**: alle 7 Modi aus `ledSetMode()` nacheinander aktivieren (Demo-Sketch). Visuell verifizieren.
2. **Button-Debounce**: Oszilloskop an GPIO4, Flanken nach Debounce-Filter prüfen — keine Mehrfach-Events.
3. **Short-Press**: IDLE → RECORDING, LED-Wechsel orange → grün.
4. **Long-Press**: RECORDING 3 s halten → UPLOADING → DeepSleep.
5. **Double-Press**: zweimal kurz → kein RECORDING-Start, stattdessen Sync-Log-Eintrag.
6. **Wake-Latenz**: aus DeepSleep per Button aufwachen, Zeit bis `setup()` <1,5 s (via `esp_timer_get_time()` loggen).
7. **Akku-Kritisch-Override**: Netzteil auf <3,3 V stellen → LED blinkt rot unabhängig vom State.

## Dokumentation
- Messprotokoll in `tracking/step_09/A-05_results.md` ablegen.
- Screenshots/Fotos der LED-Zustände optional.

## Abschlusskriterium
Alle 7 Tests ✅. Keine Prell-Fehler über 100 Button-Zyklen.
