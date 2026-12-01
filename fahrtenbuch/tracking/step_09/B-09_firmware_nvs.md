# B-09 · Firmware · NVS-Partition entkoppeln + Versions-Migration

**Modell**: Opus
**Abhängigkeiten**: B-01
**Folgeschritte**: B-10, B-11

## Ziel
Tracker-Einstellungen (Locations, WLAN, Display-Counter etc.) überleben Firmware-Updates und Rollbacks.

## Änderungen

### Partition-Table
Eigene `nvs_cfg`-Partition zusätzlich zur System-NVS:

```
# partitions.csv
nvs,       data, nvs,      0x9000,   0x5000,
otadata,   data, ota,      0xe000,   0x2000,
app0,      app,  ota_0,    0x10000,  0x1E0000,
app1,      app,  ota_1,    0x1F0000, 0x1E0000,
nvs_cfg,   data, nvs,      0x3D0000, 0x20000,
spiffs,    data, spiffs,   0x3F0000, 0x10000,
```

### Config-Schema `ConfigV2`
```cpp
struct LocationCfg {
  int     slot;
  char    label[32];
  double  lat, lon;
  uint16_t radius_m;
  char    wifi_ssid[33];
  char    wifi_pass[65];
  float   speed_threshold_ms;
};

struct ConfigV2 {
  uint32_t    magic;      // 0x4B43533A 'Kanuhub:'
  uint8_t     version;    // 2
  LocationCfg locations[2];
  char        firmware_version[16];
  uint32_t    refresh_counter;  // für C-04 Display-Lebensdauer
  uint32_t    crash_counter;    // für B-13 Rollback
  uint16_t    crc16;
};
```

### API
```cpp
bool   configLoad(ConfigV2& out);
bool   configSave(const ConfigV2& cfg);
bool   configMigrateV1toV2();      // einmalig beim ersten Boot nach Update
void   configFactoryReset();
```

### Migration
- Beim Boot: `nvs_cfg` öffnen, `magic` + `version` prüfen.
- Wenn `version==1` (altes Schema) → aus altem Layout nach V2 mappen und neu schreiben.
- Wenn `version==0` / leer → Factory-Defaults.

## Hinweise
- OTA-Update rührt `nvs_cfg` nicht an → Settings überleben.
- Bei Factory-Reset Long-Press >10 s im Boot-Modus (später in Button-Logik ergänzen).
- CRC schützt vor Stromausfall mitten im Schreiben.

## Test
1. Tracker flashen V1, Locations setzen.
2. OTA auf V2 → Locations unverändert abrufbar.
3. `nvs erase` simulieren → Migration wählt Factory-Defaults.
