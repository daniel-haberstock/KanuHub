# B-02 · `/api/tracker/config.php` + WLAN-Verschlüsselung

**Modell**: Opus
**Abhängigkeiten**: B-01
**Folgeschritte**: B-05, B-06, B-10

## Ziel
Neuer Endpoint, über den der Tracker per HMAC-Auth seine vollständige Konfiguration abruft — inkl. entschlüsselten WLAN-Credentials für Primär- und Sekundär-Standort.

## Datei
`api/tracker/config.php` (GET, HMAC-Auth via `_auth.php`)

## Response
```json
{
  "tracker_id": 17,
  "ownership": "private",
  "display_name": "Danis Tracker",
  "locations": [
    { "slot": 0, "label": "Bootshaus",
      "lat": 47.7156940, "lon": 8.9634720, "radius_m": 50,
      "wifi_ssid": "Kanuhub-Bootshaus", "wifi_pass": "…",
      "speed_threshold_ms": 1.5 },
    { "slot": 1, "label": "Home",
      "lat": 47.6812340, "lon": 8.9421110, "radius_m": 40,
      "wifi_ssid": "FritzBox", "wifi_pass": "…",
      "speed_threshold_ms": 1.0 }
  ],
  "firmware_target": "1.4.0",
  "poll_mode": "normal"
}
```

## Verschlüsselung
- **AES-256-GCM**, 12-byte-IV, 16-byte-Tag, alles in `wifi_pass_enc` (`VARBINARY(128)`) binär abgelegt (IV || CIPHERTEXT || TAG).
- Server-Key: `TRACKER_WIFI_KEY` als 32-byte-Hex in `config/secrets.php` (nicht committen; Beispiel in `secrets.example.php`).
- Hilfsfunktionen in `includes/crypto.php`:
  ```php
  function trackerEncryptWifi(string $plain): string;
  function trackerDecryptWifi(string $ciphertext): string;
  ```
- PHP-`sodium_crypto_aead_aes256gcm_*` bevorzugen, Fallback auf `openssl_encrypt`.

## Sicherheit
- Endpoint liefert entschlüsselte Passwörter **nur** nach erfolgreichem HMAC-Check + htpasswd-Basic-Auth.
- Response-Body nicht cachen (`Cache-Control: no-store`).
- Log-Eintrag in `tracker_audit` bei jedem Abruf (action='config_fetch').

## Heartbeat-Entkopplung
Die Geofence-Felder aus der Heartbeat-Response werden entfernt — Tracker ruft beim Boot und bei Version-Mismatch `/config.php` separat ab. Heartbeat bleibt für battery/status/poll_mode zuständig.

## Test
- Gültige HMAC → 200 mit entschlüsseltem Passwort.
- Manipulierter Ciphertext in DB → Exception im Server-Log, Endpoint antwortet 500.
- Kein Basic-Auth → 401.
