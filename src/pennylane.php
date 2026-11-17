<?php
/**
 * Lien « Ouvrir dans Pennylane » de chaque dossier (facultatif) : avec le jeton API du cabinet (réglage « pennylane_jeton »,
 * API Pennylane pour les cabinets), la liste des dossiers est lue en lecture seule, gardée 30 minutes, et chaque SIREN
 * retrouve son dossier Pennylane. Sans jeton, rien n'est appelé ; un lien saisi dans la fiche du dossier (n'importe quel
 * logiciel) reste toujours possible. Jamais bloquant : Pennylane injoignable = pas de lien, l'écran s'affiche quand même.
 */
declare(strict_types=1);

define('PENNYLANE_API', rtrim(getenv('SUIVI_TVA_PENNYLANE') ?: 'https://app.pennylane.com/api/external', '/'));
const PENNYLANE_APP = 'https://app.pennylane.com/companies/';

function pennylane_jeton(): string
{
    return trim(reglage('pennylane_jeton'));
}

/** {SIREN: adresse du dossier dans Pennylane}. Liste du cabinet relue au plus toutes les 30 minutes ; en cas de panne, la
 *  dernière liste connue. */
function pennylane_liens(): array
{
    if (pennylane_jeton() === '' || MODE_DEMO) {
        return [];
    }
    $chemin = chemin_data('pennylane-dossiers.json');
    $cache = lire_json($chemin, []);
    if (isset($cache['t'], $cache['liens']) && time() - $cache['t'] < 1800) {
        return $cache['liens'];
    }
    $liens = [];
    try {
        for ($page = 1; $page < 100; $page++) {
            [$code, $corps] = http('GET', PENNYLANE_API . "/firm/v1/companies?page=$page&per_page=100",
                ['Authorization: Bearer ' . pennylane_jeton(), 'Accept: application/json'], null, 20);
            $r = json_decode($corps, true);
            if ($code !== 200 || !is_array($r)) {
                throw new ErreurReseau("Pennylane a répondu $code.");
            }
            foreach ($r['items'] ?? [] as $d) {
                $s = preg_replace('/\D/', '', (string)($d['siren'] ?? ''));
                if (strlen($s) === 9 && ($d['id'] ?? '') !== '') {
                    $liens[$s] = PENNYLANE_APP . rawurlencode((string)$d['id']);
                }
            }
            if ($page >= (int)($r['total_pages'] ?? 1)) {
                break;
            }
        }
    } catch (ErreurReseau $e) {
        error_log('Suivi TVA, Pennylane : ' . $e->getMessage());
        ecrire_json($chemin, ['t' => time() - 1500, 'liens' => $cache['liens'] ?? [], 'erreur' => $e->getMessage()], false);  // réessai dans 5 min
        return $cache['liens'] ?? [];
    }
    ecrire_json($chemin, ['t' => time(), 'liens' => $liens], false);
    return $liens;
}

/** État pour Paramètres › Sources. */
function pennylane_etat(): array
{
    $c = lire_json(chemin_data('pennylane-dossiers.json'), []);
    return ['configure' => pennylane_jeton() !== '', 'dossiers' => count($c['liens'] ?? []), 'erreur' => $c['erreur'] ?? null];
}
