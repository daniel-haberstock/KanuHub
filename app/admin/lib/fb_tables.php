<?php
/**
 * Tabellen-Definitionen für die generische Fahrtenbuch-Verwaltung.
 *
 * Format pro Tabelle:
 *   'table'   => DB-Tabelle
 *   'label'   => Anzeigename
 *   'pk'      => Primary-Key-Spalte (Default: 'id')
 *   'order'   => Default-ORDER-BY
 *   'columns' => [
 *       'spalte' => [
 *           'label' => 'Anzeige',
 *           'type'  => 'text'|'textarea'|'number'|'date'|'datetime'|'time'|'bool'|'enum'|'fk'|'color'|'json'|'readonly',
 *           'enum'  => [...] (bei type=enum),
 *           'fk'    => ['table' => 'members', 'label_col' => "CONCAT(first_name,' ',last_name)"],
 *           'list'  => bool (true = in Liste anzeigen, default false),
 *           'required' => bool,
 *           'help'  => string,
 *           'maxlen'=> int,
 *       ]
 *   ]
 *   'note'    => Hinweis-Text oben auf der Seite
 */

function fb_tables(): array {
    return [
        // ── Boote ──────────────────────────────────────────────
        'boats' => [
            'table' => 'boats',
            'label' => 'Boote',
            'order' => 'boat_type ASC, boat_name ASC',
            'note'  => 'Boots-Stammdaten. Änderungen wirken sofort in der App.',
            'columns' => [
                'id'              => ['type' => 'readonly', 'label' => 'ID', 'list' => true],
                'boat_name'       => ['type' => 'text',     'label' => 'Name', 'required' => true, 'maxlen' => 100, 'list' => true],
                'boat_type'       => ['type' => 'enum',     'label' => 'Typ', 'required' => true, 'list' => true,
                    'enum' => ['Seekajak','Tourenkajak','Freizeitkajak','Rennkajak','Surf Ski','Faltboot','Modul-Kajak','Packraft','Canadier','Wildwasser Kajak','Wildwasser-Canadier','Outrigger','SUP','Anhänger']],
                'seats'           => ['type' => 'number',   'label' => 'Plätze', 'required' => true, 'list' => true],
                'storage_location'=> ['type' => 'text',     'label' => 'Lagerort', 'maxlen' => 255],
                'valid_until'     => ['type' => 'date',     'label' => 'Im Bestand bis', 'help' => 'Leer = unbegrenzt'],
                'boat_image'      => ['type' => 'text',     'label' => 'Bild-URL', 'maxlen' => 500, 'help' => 'Relativer Pfad oder absolute URL'],
                'video_url'       => ['type' => 'text',     'label' => 'Video-URL', 'maxlen' => 500],
                'note_start'      => ['type' => 'textarea', 'label' => 'Hinweis bei Fahrtbeginn'],
                'note_end'        => ['type' => 'textarea', 'label' => 'Hinweis bei Rückkehr'],
                'boat_details'    => ['type' => 'json',     'label' => 'Steckbrief (JSON)', 'help' => 'Frei strukturierte Boot-Details'],
            ],
        ],

        // ── Gewässer ───────────────────────────────────────────
        'waters' => [
            'table' => 'waters',
            'label' => 'Gewässer',
            'order' => 'name ASC',
            'note'  => 'Gewässer-Stammdaten — werden bei Strecken referenziert.',
            'columns' => [
                'id'          => ['type' => 'readonly', 'label' => 'ID', 'list' => true],
                'name'        => ['type' => 'text',     'label' => 'Name', 'required' => true, 'maxlen' => 255, 'list' => true],
                'description' => ['type' => 'textarea', 'label' => 'Beschreibung'],
            ],
        ],

        // ── Strecken ───────────────────────────────────────────
        'routes' => [
            'table' => 'routes',
            'label' => 'Strecken',
            'order' => 'start_point ASC',
            'note'  => 'Vordefinierte Strecken mit Distanzen.',
            'columns' => [
                'id'                  => ['type' => 'readonly', 'label' => 'ID', 'list' => true],
                'start_point'         => ['type' => 'text',     'label' => 'Startpunkt', 'required' => true, 'maxlen' => 255, 'list' => true],
                'end_point'           => ['type' => 'text',     'label' => 'Endpunkt',   'required' => true, 'maxlen' => 255, 'list' => true],
                'water_id'            => ['type' => 'fk',       'label' => 'Gewässer',   'list' => true,
                                          'fk' => ['table' => 'waters', 'label_col' => 'name']],
                'distance'            => ['type' => 'number',   'label' => 'Distanz (km)', 'required' => true, 'list' => true, 'step' => '0.1'],
                'is_roundtrip'        => ['type' => 'bool',     'label' => 'Rundfahrt'],
                'start_is_boathouse'  => ['type' => 'bool',     'label' => 'Start am Bootshaus'],
                'description'         => ['type' => 'textarea', 'label' => 'Beschreibung', 'maxlen' => 500],
            ],
        ],

        // ── Lokale Events ──────────────────────────────────────
        'local_events' => [
            'table' => 'local_events',
            'label' => 'Lokale Events',
            'order' => 'is_active DESC, name ASC',
            'note'  => 'Wiederkehrende und einmalige Vereins-Events (z.B. Paddeltreff).',
            'columns' => [
                'id'              => ['type' => 'readonly', 'label' => 'ID', 'list' => true],
                'name'            => ['type' => 'text',     'label' => 'Name', 'required' => true, 'maxlen' => 255, 'list' => true],
                'description'     => ['type' => 'textarea', 'label' => 'Beschreibung'],
                'start_time'      => ['type' => 'time',     'label' => 'Uhrzeit', 'required' => true, 'list' => true],
                'color'           => ['type' => 'color',    'label' => 'Farbe', 'required' => true],
                'icon'            => ['type' => 'text',     'label' => 'Icon (Bootstrap-Klasse)', 'maxlen' => 50, 'help' => 'z.B. bi-calendar-event'],
                'is_recurring'    => ['type' => 'bool',     'label' => 'Wiederkehrend', 'list' => true],
                'recurrence_type' => ['type' => 'enum',     'label' => 'Wiederholungs-Typ', 'enum' => ['', 'weekly', 'monthly']],
                'recurrence_day'  => ['type' => 'number',   'label' => 'Tag', 'help' => 'Bei weekly: 1=Mo..7=So, bei monthly: 1-31'],
                'one_time_date'   => ['type' => 'date',     'label' => 'Einmaliges Datum'],
                'valid_from'      => ['type' => 'date',     'label' => 'Gültig ab'],
                'valid_to'        => ['type' => 'date',     'label' => 'Gültig bis'],
                'is_active'       => ['type' => 'bool',     'label' => 'Aktiv', 'list' => true],
            ],
        ],

        // ── Boot-Schäden ───────────────────────────────────────
        'boat_damages' => [
            'table' => 'boat_damages',
            'label' => 'Boots-Schäden',
            'order' => 'is_fixed ASC, id DESC',
            'note'  => 'Gemeldete Schäden — Reparatur-Status hier pflegen.',
            'columns' => [
                'id'                 => ['type' => 'readonly', 'label' => 'ID', 'list' => true],
                'boat_id'            => ['type' => 'fk', 'label' => 'Boot', 'required' => true, 'list' => true,
                                         'fk' => ['table' => 'boats', 'label_col' => 'boat_name']],
                'damage_type'        => ['type' => 'enum', 'label' => 'Status', 'required' => true, 'list' => true,
                                         'enum' => ['Boot voll nutzbar','Boot eingeschränkt nutzbar','Boot nicht nutzbar']],
                'damage_description' => ['type' => 'textarea', 'label' => 'Schaden-Beschreibung', 'required' => true],
                'reporter_name'      => ['type' => 'text', 'label' => 'Gemeldet von (Name)', 'maxlen' => 255, 'list' => true],
                'is_fixed'           => ['type' => 'bool', 'label' => 'Repariert', 'list' => true],
                'fixed_by_name'      => ['type' => 'text', 'label' => 'Repariert von', 'maxlen' => 255],
                'repair_cost'        => ['type' => 'number', 'label' => 'Material-Kosten (€)', 'step' => '0.01'],
                'work_hours'         => ['type' => 'number', 'label' => 'Arbeits-Stunden', 'step' => '0.5'],
            ],
        ],

        // ── Boot-Reservierungen ────────────────────────────────
        'boat_reservations' => [
            'table' => 'boat_reservations',
            'label' => 'Boot-Reservierungen',
            'order' => 'reservation_start DESC',
            'note'  => 'Alle Boot-Reservierungen. Vergangene können gelöscht werden.',
            'columns' => [
                'id'                => ['type' => 'readonly', 'label' => 'ID', 'list' => true],
                'boat_id'           => ['type' => 'fk', 'label' => 'Boot', 'required' => true, 'list' => true,
                                        'fk' => ['table' => 'boats', 'label_col' => 'boat_name']],
                'member_name'       => ['type' => 'text', 'label' => 'Mitglieder-Name', 'maxlen' => 255, 'list' => true],
                'reservation_type'  => ['type' => 'enum', 'label' => 'Typ', 'enum' => ['ONETIME','WEEKLY','WEEKLY_LIMITED']],
                'reservation_start' => ['type' => 'datetime', 'label' => 'Start', 'required' => true, 'list' => true],
                'reservation_end'   => ['type' => 'datetime', 'label' => 'Ende', 'required' => true, 'list' => true],
                'reason'            => ['type' => 'textarea', 'label' => 'Grund/Tour', 'required' => true],
                'phone'             => ['type' => 'text', 'label' => 'Telefon', 'maxlen' => 50],
            ],
        ],

        // ── Arbeitsdienst ──────────────────────────────────────
        'work_hours' => [
            'table' => 'work_hours',
            'label' => 'Arbeitsdienst-Stunden',
            'order' => 'work_date DESC, id DESC',
            'note'  => 'Arbeitsdienst-Einträge pro Mitglied.',
            'columns' => [
                'id'           => ['type' => 'readonly', 'label' => 'ID', 'list' => true],
                'member_id'    => ['type' => 'fk', 'label' => 'Mitglied', 'required' => true, 'list' => true,
                                   'fk' => ['table' => 'members', 'label_col' => "CONCAT(first_name,' ',last_name)"]],
                'work_date'    => ['type' => 'date', 'label' => 'Datum', 'required' => true, 'list' => true],
                'hours'        => ['type' => 'number', 'label' => 'Stunden', 'required' => true, 'step' => '0.1', 'list' => true],
                'description'  => ['type' => 'textarea', 'label' => 'Tätigkeit', 'required' => true],
                'work_leader'  => ['type' => 'text', 'label' => 'Arbeitsdienst-Leiter', 'maxlen' => 255],
            ],
        ],

        // ── Administratoren ────────────────────────────────────
        'admins' => [
            'table' => 'admins',
            'label' => 'Administratoren',
            'order' => 'username ASC',
            'note'  => '⚠ Passwörter werden als BCrypt-Hash gespeichert. Klartext-Passwort beim Erstellen vergeben → wird automatisch gehasht.',
            'pw_field' => 'password',  // dieses Feld wird gehasht
            'columns' => [
                'id'         => ['type' => 'readonly', 'label' => 'ID', 'list' => true],
                'username'   => ['type' => 'text', 'label' => 'Username', 'required' => true, 'maxlen' => 100, 'list' => true],
                'password'   => ['type' => 'text', 'label' => 'Passwort (Klartext beim Setzen)', 'maxlen' => 100, 'help' => 'Leer lassen = nicht ändern'],
                'created_at' => ['type' => 'readonly', 'label' => 'Erstellt', 'list' => true],
            ],
        ],

        // ── System-Meldungen ───────────────────────────────────
        'system_messages' => [
            'table' => 'system_messages',
            'label' => 'System-Meldungen',
            'order' => 'is_active DESC, msg_key ASC',
            'note'  => 'Globale Hinweis-Banner für die App / das Fahrtenbuch.',
            'columns' => [
                'id'         => ['type' => 'readonly', 'label' => 'ID', 'list' => true],
                'msg_key'    => ['type' => 'text', 'label' => 'Key', 'required' => true, 'maxlen' => 100, 'list' => true],
                'msg_label'  => ['type' => 'text', 'label' => 'Bezeichnung (intern)', 'required' => true, 'maxlen' => 255, 'list' => true],
                'msg_text'   => ['type' => 'textarea', 'label' => 'Meldung', 'required' => true],
                'msg_type'   => ['type' => 'enum', 'label' => 'Typ', 'enum' => ['danger','warning','info','secondary'], 'list' => true],
                'msg_icon'   => ['type' => 'text', 'label' => 'Icon (Bootstrap)', 'maxlen' => 100],
                'is_active'  => ['type' => 'bool', 'label' => 'Aktiv', 'list' => true],
            ],
        ],
    ];
}
