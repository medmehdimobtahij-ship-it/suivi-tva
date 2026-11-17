<?php
/**
 * Suivi TVA (PHP) : point d'entrée unique. Sert la page de l'interface et l'API (/api/…) ; les fichiers de l'interface
 * (app.js, tva.js, styles.css, logo, police, lecteur sql.js) sont servis directement par le serveur web.
 * Données dans ../data (ou ../data-demo en démo), jamais publiques.
 */
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('expose_php', '0');
header_remove('X-Powered-By');
$src = dirname(__DIR__) . '/src';
require "$src/noyau.php";
// curl et openssl ne servent qu'à la connexion Microsoft : inutiles en démo ou sans application Microsoft réglée
$extensions = MODE_DEMO || reglage('microsoft_client_id') === '' ? ['mbstring', 'json', 'session'] : ['mbstring', 'json', 'session', 'curl', 'openssl'];
$manquantes = array_values(array_filter($extensions, fn($e) => !extension_loaded($e)));
if ($manquantes || PHP_VERSION_ID < 80200) {  // hébergement mal réglé : on le dit clairement plutôt qu'une page blanche
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Suivi TVA : PHP 8.2 ou plus récent est nécessaire (ici ' . PHP_VERSION . ')'
        . ($manquantes ? ', avec les extensions : ' . implode(', ', $manquantes) . ' (php.ini : lignes extension=…).' : '.'));
}
foreach (['comptes', 'microsoft', 'securite', 'tva', 'portefeuille', 'pennylane', 'api', 'demo'] as $m) {
    require "$src/$m.php";
}
demo_initialiser();  // mode démo : données fictives créées au premier lancement (rien sinon)

// En-têtes de sécurité (OWASP) : rien d'extérieur ne s'exécute, la page ne s'affiche dans aucun cadre, rien ne fuit vers
// d'autres sites. 'wasm-unsafe-eval' : le lecteur de bases SQLite (sql.js, WebAssembly) de l'import ComptaZap.
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self' 'wasm-unsafe-eval'; "
    . "connect-src 'self'; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=(), interest-cohort=()');
header('Cross-Origin-Opener-Policy: same-origin');
header('Cross-Origin-Resource-Policy: same-origin');
if (en_https()) {
    header('Strict-Transport-Security: max-age=63072000; includeSubDomains');
}

$methode = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$chemin = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

if (!str_starts_with($chemin, '/api/')) {
    if ($chemin === '/' || $chemin === '/index.html') {
        $hote = strtolower((string)parse_url(origine(), PHP_URL_HOST));
        if (connexion_microsoft_disponible() && PHP_SAPI === 'cli-server' && in_array($hote, ['127.0.0.1', '[::1]'], true) && !isset($_GET['state'])) {
            // Microsoft revient toujours sur localhost : même adresse dès le départ, sinon le cookie de connexion serait perdu
            $port = parse_url(origine(), PHP_URL_PORT);
            header('Location: http://localhost' . ($port ? ":$port" : '') . ($_SERVER['REQUEST_URI'] ?? '/'), true, 302);
            exit;
        }
        if (microsoft_flux_attendu((string)($_GET['state'] ?? ''))) {  // retour de la page Microsoft
            (new Api())->retour_microsoft();
        }
        if (MODE_DEMO && isset($_GET['demo'])) {  // démo seulement : connexion directe au compte de démonstration
            ouvrir_session(['identifiant' => DEMO_IDENTIFIANT, 'nom' => DEMO_NOM], 'mot_de_passe');
            header('Location: /', true, 302);
            exit;
        }
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-cache');
        readfile("$src/page.html");
        exit;
    }
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Introuvable.');
}

try {
    if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > (in_array($chemin, ['/api/tva/import', '/api/tva/fichier'], true) ? 12 : 2) * 1024 * 1024) {
        arret(413, 'Envoi trop volumineux.');
    }
    (new Api())->traiter($methode, $chemin);
} catch (Arret $e) {
    json_reponse($e->statut, $e->corps);
} catch (ErreurSaisie $e) {
    json_reponse(422, ['champs' => $e->champs]);
} catch (ErreurEnregistrement $e) {
    error_log('Suivi TVA : ' . $e);
    json_reponse(500, ['erreur' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('Suivi TVA : ' . $e);
    json_reponse(500, ['erreur' => 'Erreur du serveur.']);
}
