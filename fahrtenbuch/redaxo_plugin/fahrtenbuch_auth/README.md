# Fahrtenbuch Auth API - REDAXO Plugin

Dieses REDAXO Plugin stellt eine API für die Authentifizierung mit dem `fahrtenbuch_passwort` Feld bereit.

## Installation

1. Kopiere den Ordner `fahrtenbuch_auth` nach `redaxo/src/addons/`
2. Gehe im REDAXO Backend zu "Addons"
3. Installiere und aktiviere das Addon "Fahrtenbuch Auth API"

## Verwendung

### API-Endpunkt

**URL:** `POST /api/fahrtenbuch/auth`

### Request

```json
{
  "email": "user@example.com",
  "password": "password123"
}
```

### Response bei Erfolg

```json
{
  "success": true,
  "ycom_user_id": 123,
  "email": "user@example.com",
  "first_name": "Max",
  "last_name": "Mustermann",
  "salutation": "Herr",
  "status": "Aktiv",
  "message": "Authentifizierung erfolgreich"
}
```

### Response bei Fehler

```json
{
  "success": false,
  "message": "Ungültige Anmeldedaten"
}
```

## Passwort-Prüfung

Das Plugin prüft Passwörter in folgender Reihenfolge:

1. **`fahrtenbuch_passwort`** (bevorzugt) - Klartext-Vergleich
2. **`password`** (Fallback) - Abhängig von `password_hash_type`:
   - `bcrypt` - Standard PHP password_verify()
   - `sha1` - SHA1-Hash
   - `sha256` - SHA256-Hash
   - Sonstige - Klartext-Vergleich

## Status-Mapping

YCom Groups werden wie folgt gemappt:

- `1` → Aktiv (Vollmitglied)
- `2` → Gastmitglied
- `3` → Jugendmitglied
- `4` → Ehrenmitglied (Vorstand)
- `5` → Passiv (Passivmitglied)

Wenn ein Benutzer in mehreren Gruppen ist (komma-separiert), wird nur die erste Gruppe verwendet.

## Beispiel-Integration im Fahrtenbuch

```javascript
// In api/statistics/login.php oder ähnlichen
fetch('/api/fahrtenbuch/auth', {
    method: 'POST',
    headers: {
        'Content-Type': 'application/json'
    },
    body: JSON.stringify({
        email: 'user@example.com',
        password: 'password123'
    })
})
.then(response => response.json())
.then(data => {
    if (data.success) {
        console.log('Login erfolgreich:', data);
        // Weiterleitung oder Session setzen
    } else {
        console.error('Login fehlgeschlagen:', data.message);
    }
});
```

## Sicherheitshinweise

- Das Plugin sollte nur über HTTPS verwendet werden
- CORS-Header sind standardmäßig auf `*` gesetzt - für Produktion anpassen!
- Das `fahrtenbuch_passwort` wird im Klartext gespeichert - nur für interne Nutzung gedacht

## Entwickler-Hinweise

Die API-Datei befindet sich in `lib/api_auth.php` und kann nach Bedarf angepasst werden.

Falls du die Authentifizierung mit der Fahrtenbuch-Datenbank verknüpfen möchtest, kannst du in `lib/api_auth.php` eine zusätzliche PDO-Verbindung zur Fahrtenbuch-DB herstellen.
