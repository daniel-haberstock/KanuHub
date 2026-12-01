<?php
// Diese Seite wird nicht mehr verwendet. Vorstands-Status wird automatisch
// vom Mitglieder-Sync gepflegt (bekannte_nutzer.rolle = 'vorstand' wenn status = 'Vorstand').
require_once __DIR__ . '/../../../config/config.php';
header('Location: ../../index.php');
exit;
