# Step 09 – Tracker-Erweiterungen: Button/LED · Privat-Tracker · RTC+Display

Status: **geplant**
Basis-Plan: `C:\Users\danie\.claude\plans\graceful-coalescing-quilt.md`

Dieses Dokument ist der **Index**. Jeder Schritt liegt als eigene Datei in
`tracking/step_09/` — so werden Tokens beim Bearbeiten eines einzelnen Schritts
nicht durch das komplette Konzept aufgebraucht.

**Modellregel**:
- **Opus** → FSM in `firmware/main.cpp`, Krypto, Multi-Location-Logik, Display-Strategie.
- **Sonnet** → DB, PHP-APIs, UIs, Treiber-Boilerplate, Hardware-Design, Tests.

---

## Teil A — Button + RGB-LED (Basic)

| Schritt | Beschreibung                            | Modell   | Datei |
|---------|-----------------------------------------|----------|-------|
| A-01    | Gesamt-Schaltplan + BOM (Basic)         | Sonnet   | [step_09/A-01_schematic_basic.md](step_09/A-01_schematic_basic.md) |
| A-02    | Firmware `led.h/.cpp`                   | Sonnet   | [step_09/A-02_firmware_led.md](step_09/A-02_firmware_led.md) |
| A-03    | Firmware `button.h/.cpp`                | Sonnet   | [step_09/A-03_firmware_button.md](step_09/A-03_firmware_button.md) |
| A-04    | FSM-Integration Button + LED            | **Opus** | [step_09/A-04_fsm_button_led.md](step_09/A-04_fsm_button_led.md) |
| A-05    | Steckbrett-Tests Basic                  | Sonnet   | [step_09/A-05_hardware_tests.md](step_09/A-05_hardware_tests.md) |

## Teil B — Privat-Tracker

| Schritt | Beschreibung                                     | Modell   | Datei |
|---------|--------------------------------------------------|----------|-------|
| B-01    | DB-Migration Ownership/Access/Locations          | Sonnet   | [step_09/B-01_db_migration.md](step_09/B-01_db_migration.md) |
| B-02    | `/api/tracker/config.php` + WLAN-Krypto          | **Opus** | [step_09/B-02_api_config.md](step_09/B-02_api_config.md) |
| B-03    | API Ownership (Slaves/Rename/Locations)          | Sonnet   | [step_09/B-03_api_ownership.md](step_09/B-03_api_ownership.md) |
| B-04    | API Claim-Flow (Unclaimed ↔ Trip)                | Sonnet   | [step_09/B-04_api_claim.md](step_09/B-04_api_claim.md) |
| B-05    | Admin-UI Ownership/Transfer                      | Sonnet   | [step_09/B-05_admin_ui.md](step_09/B-05_admin_ui.md) |
| B-06    | Member-UI „Mein Tracker"                         | Sonnet   | [step_09/B-06_member_ui_mein_tracker.md](step_09/B-06_member_ui_mein_tracker.md) |
| B-07    | Tracker-Dropdown im new-trip-modal               | Sonnet   | [step_09/B-07_new_trip_modal_dropdown.md](step_09/B-07_new_trip_modal_dropdown.md) |
| B-08    | Claim-Flow im Nachtragen-Modal                   | Sonnet   | [step_09/B-08_nachtragen_claim.md](step_09/B-08_nachtragen_claim.md) |
| B-09    | Firmware NVS entkoppelt + V1→V2-Migration        | **Opus** | [step_09/B-09_firmware_nvs.md](step_09/B-09_firmware_nvs.md) |
| B-10    | Firmware Multi-Location-FSM                      | **Opus** | [step_09/B-10_firmware_multi_location.md](step_09/B-10_firmware_multi_location.md) |
| B-11    | Firmware Standalone-Session (Button-Start)       | **Opus** | [step_09/B-11_firmware_standalone_session.md](step_09/B-11_firmware_standalone_session.md) |
| B-12    | Low-Battery-E-Mail-Alert                         | Sonnet   | [step_09/B-12_low_battery_alert.md](step_09/B-12_low_battery_alert.md) |
| B-13    | OTA-Rollback + `tracker_audit`                   | Sonnet   | [step_09/B-13_audit_ota_rollback.md](step_09/B-13_audit_ota_rollback.md) |
| B-14    | End-to-End-Test Privat-Tracker                   | Sonnet   | [step_09/B-14_e2e_test.md](step_09/B-14_e2e_test.md) |

## Teil C — Premium-Kit (RTC + E-Paper)

| Schritt | Beschreibung                              | Modell   | Datei |
|---------|-------------------------------------------|----------|-------|
| C-01    | PCB-Redesign Premium                      | Sonnet   | [step_09/C-01_pcb_premium.md](step_09/C-01_pcb_premium.md) |
| C-02    | BOM Premium                               | Sonnet   | [step_09/C-02_bom_premium.md](step_09/C-02_bom_premium.md) |
| C-03    | Firmware `rtc.h/.cpp`                     | Sonnet   | [step_09/C-03_firmware_rtc.md](step_09/C-03_firmware_rtc.md) |
| C-04    | Firmware `display.h/.cpp` + Layout        | **Opus** | [step_09/C-04_firmware_display.md](step_09/C-04_firmware_display.md) |
| C-05    | Firmware `ioexp.h/.cpp` (MCP23008)        | Sonnet   | [step_09/C-05_firmware_ioexp.md](step_09/C-05_firmware_ioexp.md) |
| C-06    | FSM-Hook Display-Refresh                  | **Opus** | [step_09/C-06_fsm_display_hook.md](step_09/C-06_fsm_display_hook.md) |
| C-07    | QR-Code-Renderer                          | Sonnet   | [step_09/C-07_qr_renderer.md](step_09/C-07_qr_renderer.md) |
| C-08    | Prototyp-Tests Premium                    | Sonnet   | [step_09/C-08_prototype_tests.md](step_09/C-08_prototype_tests.md) |
| C-09    | Build-Flags Basic vs. Premium             | Sonnet   | [step_09/C-09_build_flags.md](step_09/C-09_build_flags.md) |

---

## Abhängigkeitsgraph

```
A-01 → A-02 → A-03 → A-04 → A-05

B-01 → { B-02, B-03, B-04 } → { B-05, B-06, B-07, B-08 }
B-01 → B-09 → { B-10, B-11 } → B-14
B-13 parallel nach B-01
A-04 ↔ B-11          (Button-Semantik ↔ Standalone-Session)

C-01 ↔ A-01          (Premium: RGB-LED extern entfällt)
C-03 nach A-05
C-04, C-06 nach B-10 (Display zeigt aktiven Location-Slot)
C-09 zuletzt
```

## Modellzählung

| Modell  | Schritte                                                                          | Σ  |
|---------|-----------------------------------------------------------------------------------|----|
| Opus    | A-04, B-02, B-09, B-10, B-11, C-04, C-06                                          | 7  |
| Sonnet  | A-01, A-02, A-03, A-05, B-01, B-03…B-08, B-12, B-13, B-14, C-01…C-03, C-05, C-07…C-09 | 21 |

## Konvention
Pro abgeschlossenem Schritt: in der Tabelle oben `✅` vor den Schritt-Namen,
Abweichungs-Notiz am Kopf der jeweiligen `step_09/*.md`-Datei (analog Steps 01–08).
