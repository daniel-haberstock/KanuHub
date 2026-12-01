# B-14 · End-to-End-Test Privat-Tracker

**Modell**: Sonnet
**Abhängigkeiten**: B-02…B-11
**Folgeschritte**: —

## Ziel
Kompletten Flow eines Privat-Trackers einmal durchspielen.

## Testszenario
1. **Enrollment**: Admin markiert Tracker #42 als verkauft, Owner = Member M.
2. **Slave**: Master M fügt Slave S hinzu (via „Mein Tracker").
3. **Sekundär-Standort**: M konfiguriert Home-Geofence + WLAN in Slot 1.
4. **Config-Pull**: Tracker bootet zu Hause → `/api/tracker/config.php` liefert beide Locations inkl. entschlüsseltes WLAN-Passwort.
5. **Button-Start ohne Web-Trip**: M drückt kurz Button → LED grün, Aufzeichnung läuft.
6. **Fahrt** ~20 min im Home-Umfeld.
7. **Button-Stop**: LED wechselt auf orange-blink, Tracker verbindet mit Home-WLAN, lädt Punkte hoch.
8. **Server-Side**: `tracker_sessions`-Zeile mit `source='device', unclaimed=1, trip_id=NULL`, `tracker_stats` gerechnet.
9. **Claim**: M öffnet Fahrtenbuch → Banner zeigt offene Session → legt Fahrt an → Session bekommt `trip_id`, `unclaimed=0`.
10. **OTA**: Admin rollt neue Firmware aus → nach Update sind `tracker_locations` + `tracker_access` unverändert.
11. **Slave-Test**: S loggt ein → sieht Tracker im Dropdown „Meine Tracker". Versucht Location zu ändern → 403.

## Protokoll
`tracking/step_09/B-14_results.md` mit Screenshot-Referenzen, DB-Snapshots vor/nach jedem Schritt, Firmware-Log-Exzerpten.

## Abschlusskriterium
Alle 11 Punkte erfolgreich. Keine unerwarteten Einträge in `tracker_audit` (nur die dokumentierten Events).
