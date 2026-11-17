<?php
/**
 * Tests : appelle une fonction du suivi avec des arguments JSON (entrée standard : {"f": "tva_attendues", "args": [...]}) et
 * écrit le résultat en JSON. Seulement en ligne de commande, et seulement les fonctions des échéances, du portefeuille et la
 * sortie réseau (http). Une exception est rendue comme {"exception": classe, "message": …}.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit;
}
$src = dirname(__DIR__) . '/src';
foreach (['noyau', 'comptes', 'microsoft', 'securite', 'tva', 'portefeuille', 'pennylane', 'api', 'demo'] as $m) {
    require "$src/$m.php";
}
$d = json_decode((string)stream_get_contents(STDIN), true) ?: [];
$f = (string)($d['f'] ?? '');
if (!preg_match('/^(tva_|pf_|http$|demo_siren$)/', $f) || !function_exists($f)) {
    fwrite(STDERR, "Fonction refusée : $f\n");
    exit(2);
}
try {
    echo json_encode(['r' => $f(...($d['args'] ?? []))], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    echo json_encode(['exception' => get_class($e), 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
