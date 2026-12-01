<?php
/**
 * Kanuhub – lokale Badge-Bilder
 *
 *   /assets/badges/img.php?k=<badge_key>
 *
 * Liefert zum Badge-Schlüssel das passende SVG aus diesem Ordner.
 * Wird genutzt, solange keine externe Badge-URL (BADGE_BASE_URL) gesetzt ist.
 * Badges ohne eigenes Bild bekommen das neutrale badge-generic.svg.
 */
$key = preg_replace('/[^a-z0-9_-]/i', '', (string)($_GET['k'] ?? ''));

// Schlüssel, deren Dateiname abweicht
$alias = [
    'trips_5'  => 'trips_10',
    '1500km'   => 'diamant',
    '2000km'   => 'diamant',
];
$name = $alias[$key] ?? $key;

$dir = __DIR__;
$candidates = [
    "$dir/badge-$name.svg",
    "$dir/badge-$name-v1.svg",
    "$dir/redaxo-media/badge-$name.svg",
];
$file = "$dir/badge-generic.svg";
foreach ($candidates as $c) {
    if ($name !== '' && is_file($c)) { $file = $c; break; }
}

header('Content-Type: image/svg+xml');
header('Cache-Control: public, max-age=86400');
readfile($file);
