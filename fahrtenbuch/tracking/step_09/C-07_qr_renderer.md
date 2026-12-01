# C-07 · QR-Code-Renderer

**Modell**: Sonnet
**Abhängigkeiten**: C-04
**Folgeschritte**: —

## Ziel
QR-Code-Rendering auf dem E-Paper-Canvas, Version ≤5 (bis ~100 Zeichen), Error-Correction `M`.

## Library
`qrcode` von Richard Moore (`ricmoo/qrcode`, MIT). Sehr klein, reine Integer-Arithmetik, keine dynamische Allokation.

## API-Wrapper
```cpp
// qr.h
void qrDraw(GxEPD2_GFX& gfx, int x, int y, int pixelSize,
            const char* payload);
```

## Implementierung
```cpp
void qrDraw(GxEPD2_GFX& gfx, int x, int y, int px, const char* payload) {
  QRCode qr;
  uint8_t buf[qrcode_getBufferSize(3)];   // Version 3 = 29×29, reicht für URL
  qrcode_initText(&qr, buf, 3, ECC_MEDIUM, payload);
  for (int yy = 0; yy < qr.size; yy++) {
    for (int xx = 0; xx < qr.size; xx++) {
      if (qrcode_getModule(&qr, xx, yy)) {
        gfx.fillRect(x + xx*px, y + yy*px, px, px, GxEPD_BLACK);
      }
    }
  }
}
```

## Payload
`https://fahrtenbuch.example.org/api/fahrt/view.php?id={trip_id}`
- Für Device-Sessions ohne `trip_id`: URL zur Claim-Seite im Member-Bereich.
- Länge ≤80 Zeichen → Version 3 + ECC_M reicht.

## Platzierung im Layout (C-04)
- Unten rechts, ~60×60 px. Bei `pixelSize=2` → 29×29·2 = 58 px.

## Test
- QR vom Display mit Handy gescannt → öffnet korrekte Fahrt.
- Kontrast ausreichend bei E-Paper-Graustufen.
