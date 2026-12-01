<?php
/** Für Datei-Downloads (CSV/XML/Druck) vor dem HTML-Header: nur Login prüfen, keine Ausgabe. */
require_once __DIR__ . '/../../../api/lib/verein.php';
require_once __DIR__ . '/../../../api/lib/auth.php';
session_init();
if (empty($_SESSION['user_id']) || ($_SESSION['rolle'] ?? '') !== 'vorstand') { http_response_code(403); exit('Kein Zugriff'); }
vv_tabellen();
