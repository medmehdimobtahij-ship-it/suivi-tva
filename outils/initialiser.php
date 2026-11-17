<?php
/**
 * Crée les comptes de l'équipe listés dans le réglage « comptes » (config.json ou SUIVI_TVA_COMPTES) s'ils n'existent pas
 * encore, et affiche une seule fois leur mot de passe provisoire (à changer dans Paramètres › Sécurité). Ne touche jamais
 * un compte existant : à relancer après avoir ajouté quelqu'un au réglage.
 *   php outils/initialiser.php          (affichage lisible)
 *   php outils/initialiser.php --json   (tests automatiques)
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit;
}
require dirname(__DIR__) . '/src/noyau.php';
require dirname(__DIR__) . '/src/comptes.php';

if (MODE_DEMO) {
    exit("Mode démo : le compte demo / demo est créé tout seul au premier lancement.\n");
}
$crees = sous_verrou(fn() => comptes_initialiser());
cle_secrete();
if (in_array('--json', $argv, true)) {
    echo json_encode($crees), "\n";
    exit;
}
if (!comptes_initiaux()) {
    echo "\n  Aucun compte à créer : renseignez « comptes » dans config.json (voir config.exemple.json),\n"
        . "  par exemple \"comptes\": \"claire:Claire Moreau,paul:Paul Bernard\".\n\n";
    exit(1);
}
if ($crees) {
    echo "\n  Comptes créés. Mots de passe provisoires (à changer dans Paramètres › Sécurité) :\n";
    foreach ($crees as $id => $mdp) {
        echo "    $id : $mdp\n";
    }
    echo "\n";
} else {
    echo "\n  Tous les comptes existent déjà (data/comptes.json).\n\n";
}
