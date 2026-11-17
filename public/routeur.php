<?php
// Lancement local (sans Apache) : php -S 127.0.0.1:8105 -t public public/routeur.php (ou demo.bat / demo.sh)
$chemin = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$fichier = realpath(__DIR__ . $chemin);
if ($chemin !== '/' && $fichier && str_starts_with($fichier, __DIR__) && is_file($fichier) && !str_ends_with($fichier, '.php')) {
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-cache');
    return false;  // fichier de l'interface : servi tel quel
}
require __DIR__ . '/index.php';
