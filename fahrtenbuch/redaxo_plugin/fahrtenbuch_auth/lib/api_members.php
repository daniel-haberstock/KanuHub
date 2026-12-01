<?php
/**
 * Fahrtenbuch Members API
 *
 * Gibt alle aktiven YCom-Mitglieder mit ihren Gruppen-Zuordnungen zurueck.
 *
 * Endpunkt: GET /api/fahrtenbuch/members
 *
 * Auth: Bearer-Token
 *
 * Response (JSON):
 * {
 *   "success": true,
 *   "members": [
 *     {
 *       "id": 123,
 *       "first_name": "Max",
 *       "last_name": "Mustermann",
 *       "email": "max@example.com",
 *       "membership_no": "12345",
 *       "status": "Aktiv",       // legacy: erstes Gruppen-Mapping (Backward-Compat)
 *       "groups": ["Vollmitglied","Vorstand"],   // alle Gruppen-Namen
 *       "group_ids": [1, 4]                      // alle Gruppen-IDs
 *     }, ...
 *   ]
 * }
 */

header('Content-Type: application/json');

// Bearer-Token-Authentifizierung (Server-to-Server)
$authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
// Gleicher Wert wie FAHRTENBUCH_API_KEY im Fahrtenbuch (mind. 32 Zeichen)
$expectedToken = getenv('FAHRTENBUCH_API_KEY') ?: 'HIER-EIGENEN-TOKEN-EINTRAGEN';
if (!preg_match('/^Bearer\s+(.+)$/i', $authHeader, $matches) || $matches[1] !== $expectedToken) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Nur GET erlaubt']);
    exit;
}

try {
    $sql = rex_sql::factory();

    // Alle aktiven YCom-User mit ycom_groups
    $sql->setQuery('
        SELECT
            u.id,
            u.login as email,
            u.firstname,
            u.name as last_name,
            u.anrede,
            u.ycom_groups,
            u.status as ycom_status,
            CAST(u.mitglied_nr AS CHAR) as membership_no,
            u.Mitglieds_Nummer as membership_no_display
        FROM rex_ycom_user u
        WHERE u.status = :status
        ORDER BY u.name ASC, u.firstname ASC
    ', ['status' => '1']);

    // Gruppen-Stammdaten einmalig laden (id => name)
    $groupSql = rex_sql::factory();
    $groupSql->setQuery('SELECT id, name FROM rex_ycom_group');
    $groupMap = [];
    foreach ($groupSql->getArray() as $g) {
        $groupMap[(int)$g['id']] = $g['name'];
    }

    // Status-Mapping (unveraendert, Backward-Compat fuer Fahrtenbuch-Logik)
    $mapStatusFromFirstGroup = function(string $ycomGroups): string {
        $first = $ycomGroups;
        if (strpos($ycomGroups, ',') !== false) {
            $parts = explode(',', $ycomGroups);
            $first = trim($parts[0]);
        }
        if ($first == 2) return 'Gastmitglied';
        if ($first == 3) return 'Jugendmitglied';
        if ($first == 4) return 'Ehrenmitglied';
        if ($first == 5) return 'Passiv';
        return 'Aktiv';
    };

    $members = [];
    foreach ($sql->getArray() as $row) {
        $ycomGroups = $row['ycom_groups'] ?? '';
        $groupIds   = [];
        $groupNames = [];
        if ($ycomGroups !== '') {
            foreach (explode(',', $ycomGroups) as $part) {
                $gid = (int)trim($part);
                if ($gid > 0) {
                    $groupIds[] = $gid;
                    if (isset($groupMap[$gid])) {
                        $groupNames[] = $groupMap[$gid];
                    }
                }
            }
        }

        $membershipNoDisplay = $row['membership_no_display'] ?? '';
        $membershipNoInt     = $row['membership_no']         ?? '';
        $membershipNo = !empty($membershipNoDisplay) ? $membershipNoDisplay : $membershipNoInt;

        $members[] = [
            'id'             => (int)$row['id'],
            'first_name'     => $row['firstname'] ?: '',
            'last_name'      => $row['last_name'] ?: '',
            'email'          => $row['email']     ?: '',
            'membership_no'  => $membershipNo,
            'salutation'     => ($row['anrede'] == 2) ? 'Frau' : 'Herr',
            'status'         => $mapStatusFromFirstGroup($ycomGroups),
            'groups'         => $groupNames,
            'group_ids'      => $groupIds,
        ];
    }

    echo json_encode(['success' => true, 'members' => $members], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Serverfehler: ' . $e->getMessage()]);
}
