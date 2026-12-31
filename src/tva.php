<?php
/**
 * Suivi TVA : ce qu'il faut déclarer chaque mois, d'après ComptaZap, et l'avancement des dossiers dans l'équipe.
 *
 * - Données des déclarations : data/tva/comptazap-<personne>.json (régimes, dépôts, paiements), envoyées par le navigateur
 *   de chacun (bases de SON ComptaZap lues sur son PC, public/tva.js) et fusionnées par SIREN.
 * - Échéances calculées : CA3 mensuelle (ou trimestrielle, d'après les dépôts passés), acomptes 3514 de juillet et décembre
 *   et CA12 annuelle en réel simplifié ; rien en franchise. Date limite : le jour habituel du dossier (dépôts passés),
 *   reportée au jour ouvré suivant.
 * - « Déclarée » : lu dans ComptaZap (déclaration déposée pour la période), jamais coché à la main.
 * - Suivi partagé (data/tva/suivi.json) : statut de travail, qui, priorité et notes par dossier et par mois ; remarque
 *   générale, personne par défaut, régime retenu et « Plus suivi » par dossier. Chaque modification ne touche QUE son champ
 *   (plusieurs personnes peuvent travailler en même temps) ; une remarque modifiée entre-temps par un autre n'est jamais
 *   écrasée (409). Journal de toutes les modifications : data/tva/journal.jsonl.
 */
declare(strict_types=1);

// Étapes du dossier, dans l'ordre. « Déclaré » ne se choisit pas : il vient seulement de ComptaZap (dépôt vu)
const TVA_STATUTS = ['a_faire' => 'À faire', 'a_reviser' => 'À réviser', 'attente_pieces' => 'Attente de pièces', 'pret' => 'Prêt à déclarer',
    'depose' => 'Déclaré, en attente'];  // déposé sur impots.gouv, pas encore vu dans les données importées : plus d'alerte de retard
const TVA_BAISSE_MAX = 0.5;    // un import qui perd plus de la moitié des dossiers ou des déclarations est refusé (base lue à moitié)
const TVA_BAISSE_SEUIL = 10;  // en dessous de 10 lignes avant, pas de contrôle
const TVA_ANCIENS_STATUTS = ['en_cours' => 'a_reviser', 'declare' => 'pret'];  // statuts d'avant (déjà enregistrés) -> statuts actuels
const TVA_PRIORITES = ['urgent' => 'Urgent', 'normal' => 'Normal', 'attendre' => 'Peut attendre'];
const TVA_JOUR_DEFAUT = 24;  // jour limite le plus courant (dossiers sans dépôt passé)
// Régime forcé à la main dans la fiche du dossier (ComptaZap se trompe, ou le dossier a changé de régime)
const TVA_REGIMES_FORCES = ['' => 'Celui de ComptaZap', 'CA3' => 'CA3 mensuelle', 'CA3T' => 'CA3 trimestrielle', 'RSI' => 'Réel simplifié (acomptes + CA12)',
    'aucun' => 'Rien à déclarer'];
const TVA_TEXTE_MAX = 2000;

function tva_chemin(string ...$p): string
{
    return chemin_data('tva', ...$p);
}

// ---------- Données de ComptaZap (lues par le navigateur dans %APPDATA%\comptazap\data, envoyées ici) ----------

/** Import de ComptaZap par la personne $moi : son navigateur a lu les bases de SON ComptaZap (fiscal.db, clients.db) et
 *  envoie ce qui sert au suivi. Rangé par personne (data/tva/comptazap-<identifiant>.json) : les portefeuilles de chacun
 *  sont fusionnés à l'affichage, un import n'efface jamais celui d'un autre. */
function tva_importer(array $moi, array $d): array
{
    $texte = fn($v, int $max = 200) => mb_substr(trim((string)($v ?? '')), 0, $max);
    $siren = fn($v) => preg_replace('/\D/', '', (string)($v ?? ''));
    $montant = fn($v) => is_numeric($v) ? round((float)$v, 2) : null;
    $obligations = $declarations = $paiements = $forces = $ignores = [];
    foreach (array_slice((array)($d['obligations'] ?? []), 0, 5000) as $o) {
        if (strlen($s = $siren($o['siren'] ?? '')) === 9) {
            $obligations[] = ['siren' => $s, 'nom' => $texte($o['nom'] ?? ''), 'rof' => $texte($o['rof'] ?? '', 20), 'regime' => $texte($o['regime'] ?? '', 80),
                'date_creation' => $texte($o['date_creation'] ?? '', 20), 'activite' => $texte($o['activite'] ?? '')];
        }
    }
    foreach (array_slice((array)($d['declarations'] ?? []), 0, 50000) as $x) {
        if (strlen($s = $siren($x['siren'] ?? '')) === 9 && tva_date($x['periode_fin'] ?? '')) {
            $declarations[] = ['siren' => $s, 'rof' => $texte($x['rof'] ?? '', 20), 'client_name' => $texte($x['client_name'] ?? ''),
                'periode_debut' => $texte($x['periode_debut'] ?? '', 20), 'periode_fin' => $texte($x['periode_fin'] ?? '', 20),
                'regime' => $texte($x['regime'] ?? '', 80), 'type_depot' => $texte($x['type_depot'] ?? '', 80),
                'mode_transmission' => $texte($x['mode_transmission'] ?? '', 80), 'date_depot' => $texte($x['date_depot'] ?? '', 20),
                'date_limite_depot' => $texte($x['date_limite_depot'] ?? '', 20), 'montant' => $montant($x['montant'] ?? null),
                'is_credit' => !empty($x['is_credit']), 'numero_formulaire' => $texte($x['numero_formulaire'] ?? '', 30)];
        }
    }
    foreach (array_slice((array)($d['paiements'] ?? []), 0, 50000) as $x) {
        if (strlen($s = $siren($x['siren'] ?? '')) === 9) {
            $paiements[] = ['siren' => $s, 'dette_reference' => $texte($x['dette_reference'] ?? ''), 'dette_date_limite' => $texte($x['dette_date_limite'] ?? '', 20),
                'dette_montant_du' => $montant($x['dette_montant_du'] ?? null), 'paiement_date' => $texte($x['paiement_date'] ?? '', 20),
                'paiement_montant' => $montant($x['paiement_montant'] ?? null), 'solde' => $montant($x['solde'] ?? null)];
        }
    }
    foreach (array_slice((array)($d['forces'] ?? []), 0, 5000) as $x) {  // régime corrigé à la main dans ComptaZap
        if (strlen($s = $siren($x['siren'] ?? '')) === 9 && trim((string)($x['regime'] ?? '')) !== '') {
            $forces[$s] = $texte($x['regime'], 80);
        }
    }
    foreach (array_slice((array)($d['ignores'] ?? []), 0, 5000) as $x) {  // rappel écarté à la main dans ComptaZap
        if (strlen($s = $siren($x['siren'] ?? '')) === 9) {
            $ignores[] = ['siren' => $s, 'periode' => $texte($x['periode'] ?? '', 40)];
        }
    }
    if (!$obligations && !$declarations) {
        arret(422, 'Rien de lisible dans ces fichiers : choisissez fiscal.db et clients.db du dossier %APPDATA%\comptazap\data.');
    }
    if (empty($d['confirme'])) {
        $avant = lire_json(tva_chemin('comptazap-' . $moi['identifiant'] . '.json'), []);
        foreach (['obligations' => [$obligations, 'dossiers'], 'declarations' => [$declarations, 'déclarations']] as $k => [$apres, $quoi]) {
            $n = count((array)($avant[$k] ?? []));
            if ($n >= TVA_BAISSE_SEUIL && count($apres) < $n * TVA_BAISSE_MAX) {
                arret(409, 'Ces fichiers ne donnent plus que ' . count($apres) . " $quoi au lieu de $n : rien n'a été remplacé.", ['action' => 'confirmer_import']);
            }
        }
    }
    $donnees = ['recu_le' => maintenant_minutes(), 'par' => $moi['nom'], 'poste' => $texte($d['poste'] ?? '', 80),
        'maj_comptazap' => $texte($d['maj_comptazap'] ?? '', 40), 'obligations' => $obligations, 'declarations' => $declarations,
        'paiements' => $paiements, 'forces' => $forces, 'ignores' => $ignores];
    sous_verrou(fn() => ecrire_json(tva_chemin('comptazap-' . $moi['identifiant'] . '.json'), $donnees, false));
    return ['ok' => true, 'dossiers' => count($obligations), 'declarations' => count($declarations), 'paiements' => count($paiements),
        'forces' => count($forces), 'ignores' => count($ignores)];
}

/** Tous les fichiers fusionnés : {sources, obligations [siren => …], declarations [], paiements []}. Pour un dossier vu par deux
 *  postes, le régime le plus récent l'emporte ; une déclaration vue deux fois n'est gardée qu'une fois. */
function tva_comptazap(): array
{
    $sources = [];
    foreach (glob(tva_chemin('comptazap-*.json')) ?: [] as $f) {
        $d = lire_json($f, null);
        if (is_array($d)) {
            $d['personne'] = substr(basename($f, '.json'), strlen('comptazap-'));
            $sources[] = $d;
        }
    }
    usort($sources, fn($a, $b) => strcmp((string)$a['recu_le'], (string)$b['recu_le']));  // le plus récent en dernier : il l'emporte
    $obligations = $declarations = $paiements = $ignores = [];
    foreach ($sources as $s) {
        foreach ($s['obligations'] ?? [] as $o) {
            $obligations[$o['siren']] = $o + ['nom' => ''];
        }
        foreach ($s['forces'] ?? [] as $siren => $regime) {  // régime corrigé dans ComptaZap : il fait foi
            if (isset($obligations[$siren])) {
                $obligations[$siren]['regime'] = $regime;
                $obligations[$siren]['force_comptazap'] = true;
            }
        }
        foreach ($s['ignores'] ?? [] as $x) {
            $ignores[$x['siren']][] = $x['periode'];
        }
        foreach ($s['declarations'] ?? [] as $x) {
            $declarations[implode('|', [$x['siren'], $x['numero_formulaire'], $x['periode_debut'], $x['periode_fin'], $x['type_depot'], $x['date_depot']])] = $x;
        }
        foreach ($s['paiements'] ?? [] as $x) {
            $paiements[implode('|', [$x['siren'], $x['dette_reference'], $x['dette_date_limite'], $x['paiement_date']])] = $x;
        }
    }
    return ['sources' => array_map(fn($s) => ['personne' => $s['personne'], 'par' => $s['par'] ?? '', 'poste' => $s['poste'] ?? '', 'recu_le' => $s['recu_le'] ?? '',
        'maj_comptazap' => $s['maj_comptazap'] ?? ''], $sources),
        'obligations' => $obligations, 'declarations' => array_values($declarations), 'paiements' => array_values($paiements), 'ignores' => $ignores];
}

/** Rappel écarté dans ComptaZap pour cette échéance ? (période notée « 2026-10 », « 10/2026 » ou une date de la période) */
function tva_ignore(array $ignores, string $siren, array $e, string $mois): bool
{
    $fin = $e['periode_fin'] ? substr($e['periode_fin'], 0, 7) : $mois;
    foreach ($ignores[$siren] ?? [] as $p) {
        $p = trim($p);
        if ($p === '' || str_contains($p, $fin) || str_contains($p, substr($fin, 5, 2) . '/' . substr($fin, 0, 4))
            || str_contains($p, $mois) || str_contains($p, substr($mois, 5, 2) . '/' . substr($mois, 0, 4))) {
            return true;
        }
    }
    return false;
}

// ---------- Dates ----------

/** « 24/11/2026 » ou « 24/11/2026 10:58:00 » -> « 2026-11-24 » ; null sinon. */
function tva_date($texte): ?string
{
    return preg_match('#^(\d{2})/(\d{2})/(\d{4})#', trim((string)($texte ?? '')), $m) && checkdate((int)$m[2], (int)$m[1], (int)$m[3])
        ? "$m[3]-$m[2]-$m[1]" : null;
}

/** « 2026-11 » + n mois -> « 2026-12 ». */
function tva_mois_plus(string $mois, int $n): string
{
    [$a, $m] = array_map('intval', explode('-', $mois));
    $t = $a * 12 + ($m - 1) + $n;
    return sprintf('%04d-%02d', intdiv($t, 12), $t % 12 + 1);
}

function tva_dernier_jour(string $mois): string
{
    return date('Y-m-t', strtotime("$mois-01 12:00"));
}

/** Jour $j du mois (ramené au dernier jour s'il n'existe pas : 31 en novembre -> 30). */
function tva_jour_du_mois(string $mois, int $j): string
{
    return tva_ouvre(sprintf('%s-%02d', $mois, min(max($j, 1), (int)date('t', strtotime("$mois-01 12:00")))));
}

/** Jours fériés (métropole) de l'année $a : « 2026-05-14 » => true. Pâques calculé (sans l'extension calendar). */
function tva_feries(int $a): array
{
    static $cache = [];
    if (!isset($cache[$a])) {
        $b = intdiv($a, 100); $c = $a % 100; $d = intdiv($b, 4); $e = $b % 4; $g = intdiv(8 * $b + 13, 25);
        $h = (19 * ($a % 19) + $b - $d - $g + 15) % 30; $i = intdiv($c, 4); $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7; $m = intdiv(($a % 19) + 11 * $h + 19 * $l, 433);
        $mois = intdiv($h + $l - 7 * $m + 90, 25); $jour = ($h + $l - 7 * $m + 33 * $mois + 19) % 32;
        $paques = sprintf('%04d-%02d-%02d', $a, $mois, $jour);
        $f = ["$a-01-01", "$a-05-01", "$a-05-08", "$a-07-14", "$a-08-15", "$a-11-01", "$a-11-11", "$a-12-25",
            plus_jours($paques, 1), plus_jours($paques, 39), plus_jours($paques, 50)];
        $cache[$a] = array_fill_keys($f, true);
    }
    return $cache[$a];
}

/** Échéance reportée au premier jour ouvré (samedi, dimanche, jour férié : jour ouvré suivant, comme les impôts). */
function tva_ouvre(string $jour): string
{
    while ((int)date('N', strtotime("$jour 12:00")) >= 6 || isset(tva_feries((int)substr($jour, 0, 4))[$jour])) {
        $jour = plus_jours($jour, 1);
    }
    return $jour;
}

function tva_libelle_mois(string $mois, bool $annee = true): string
{
    [$a, $m] = array_map('intval', explode('-', $mois));
    return MOIS[$m - 1] . ($annee ? " $a" : '');
}

function tva_valide_mois(string $mois): bool
{
    return (bool)preg_match('/^(20\d{2})-(0[1-9]|1[0-2])$/', $mois);
}

// ---------- Échéances ----------

/** Famille d'une déclaration d'après son formulaire : CA3 (3310CA3), ACOMPTE (3514), CA12 (3517). */
function tva_famille(string $formulaire): string
{
    $f = strtoupper($formulaire);
    return str_contains($f, '3514') ? 'ACOMPTE' : (str_contains($f, '3517') || str_contains($f, 'CA12') ? 'CA12' : (str_contains($f, 'CA3') || str_contains($f, '3310') ? 'CA3' : ''));
}

/** Régime de TVA d'un dossier : 'CA3' (mini-réel, réel normal), 'RSI' (réel simplifié) ou '' (franchise, non assujetti).
 *  Le régime de ComptaZap fait foi ; s'il est inconnu, les dépôts des 15 derniers mois. */
function tva_regime(array $recentes, string $regime): string
{
    $r = strtolower(sans_accents($regime));
    if (str_contains($r, 'mini') || str_contains($r, 'normal')) {
        return 'CA3';
    }
    if (str_contains($r, 'simplifi')) {
        return 'RSI';
    }
    if (str_contains($r, 'franchise') || str_contains($r, 'non')) {
        return '';
    }
    $familles = array_unique(array_map(fn($x) => tva_famille($x['numero_formulaire']), $recentes));
    return in_array('CA3', $familles, true) ? 'CA3' : (array_intersect(['CA12', 'ACOMPTE'], $familles) ? 'RSI' : '');
}

/** Jour limite de base d'un dossier pour une famille (et un mois de l'année pour les acomptes), d'après ses dépôts des deux
 *  années avant le mois d'échéance $mois : le jour le plus fréquent (à égalité, le plus petit : un 21 tombé un samedi devient
 *  le 23). Une CA3 dont la limite n'est pas le mois suivant la période (report exceptionnel de l'administration) ne compte pas. */
function tva_jour_habituel(array $decl, string $famille, string $mois, ?int $mois_annee = null): ?int
{
    $depuis = tva_mois_plus($mois, -24) . '-01';
    $jours = [];
    foreach ($decl as $x) {
        $l = tva_date($x['date_limite_depot']);
        if (!$l || $l < $depuis || tva_famille($x['numero_formulaire']) !== $famille || ($mois_annee !== null && (int)substr($l, 5, 2) !== $mois_annee)) {
            continue;
        }
        $fin = tva_date($x['periode_fin']);
        if ($famille === 'CA3' && $fin && substr($l, 0, 7) !== tva_mois_plus(substr($fin, 0, 7), 1)) {
            continue;
        }
        $j = (int)substr($l, 8, 2);
        $jours[$j] = ($jours[$j] ?? 0) + 1;
    }
    if (!$jours) {
        return null;
    }
    uksort($jours, fn($a, $b) => [$jours[$b], $a] <=> [$jours[$a], $b]);
    return array_key_first($jours);
}

/** Déclarations attendues pour le mois d'échéance $mois (« 2026-11 » : ce qui se dépose en novembre). $force : régime retenu à
 *  la main (ou celui d'un dossier saisi) ; $jour : jour limite saisi, utilisé tant qu'aucune déclaration passée ne le donne. */
function tva_attendues(string $siren, array $decl, string $regime_cz, string $mois, ?string $creation, string $force = '', ?int $jour = null): array
{
    $debut_fenetre = tva_mois_plus($mois, -15) . '-01';
    $recentes = array_filter($decl, fn($x) => ($f = tva_date($x['periode_fin'])) && $f >= $debut_fenetre && $f < "$mois-01");
    $regime = match ($force) {'CA3', 'CA3T' => 'CA3', 'RSI' => 'RSI', 'aucun' => '', default => tva_regime($recentes, $regime_cz)};
    $mm = (int)substr($mois, 5, 2);
    $out = [];
    if ($regime === 'CA3') {
        // Trimestrielle si les derniers dépôts couvrent 3 mois ; sinon mensuelle (période = mois précédent)
        $ca3 = array_values(array_filter($recentes, fn($x) => tva_famille($x['numero_formulaire']) === 'CA3'));
        usort($ca3, fn($a, $b) => strcmp((string)tva_date($b['periode_fin']), (string)tva_date($a['periode_fin'])));
        $trimestre = $force === 'CA3T';
        if ($ca3 && $force === '') {
            $d = tva_date($ca3[0]['periode_debut']);
            $f = tva_date($ca3[0]['periode_fin']);
            $trimestre = $d && $f && ((int)substr($f, 0, 4) * 12 + (int)substr($f, 5, 2)) - ((int)substr($d, 0, 4) * 12 + (int)substr($d, 5, 2)) >= 2;
        }
        $precedent = tva_mois_plus($mois, -1);
        if (!$trimestre || in_array((int)substr($precedent, 5, 2), [3, 6, 9, 12], true)) {
            $debut = $trimestre ? tva_mois_plus($precedent, -2) : $precedent;
            $out[] = ['type' => 'CA3', 'libelle' => $trimestre ? 'CA3 ' . tva_libelle_mois($debut, false) . ' – ' . tva_libelle_mois($precedent) : 'CA3 ' . tva_libelle_mois($precedent),
                'periode_debut' => "$debut-01", 'periode_fin' => tva_dernier_jour($precedent), 'trimestre' => $trimestre,
                'date_limite' => tva_jour_du_mois($mois, tva_jour_habituel($decl, 'CA3', $mois) ?? $jour ?? TVA_JOUR_DEFAUT)];
        }
    } elseif ($regime === 'RSI') {
        if ($mm === 7 || $mm === 12) {
            $out[] = ['type' => 'ACOMPTE', 'libelle' => 'Acompte de ' . ($mm === 7 ? 'juillet' : 'décembre') . ' (3514)', 'periode_debut' => null, 'periode_fin' => null,
                'trimestre' => false, 'date_limite' => tva_jour_du_mois($mois, tva_jour_habituel($decl, 'ACOMPTE', $mois, $mm) ?? $jour ?? TVA_JOUR_DEFAUT)];
        }
        // CA12 : le mois habituel du dossier (mai si exercice civil ; 3 mois après la clôture sinon)
        $mois_ca12 = null;
        foreach ($decl as $x) {
            $l = tva_date($x['date_limite_depot']);
            if ($l && tva_famille($x['numero_formulaire']) === 'CA12') {
                $mois_ca12 = max($mois_ca12 ?? '', $l);
            }
        }
        $m_ca12 = $mois_ca12 ? (int)substr($mois_ca12, 5, 2) : 5;
        if ($mm === $m_ca12) {
            $out[] = ['type' => 'CA12', 'libelle' => 'CA12 annuelle (3517)', 'periode_debut' => null, 'periode_fin' => null, 'trimestre' => false,
                'date_limite' => $mois_ca12 ? tva_jour_du_mois($mois, (int)substr($mois_ca12, 8, 2)) : tva_jour_du_mois($mois, 5)];
        }
    }
    // Dossier créé après la période : rien à déclarer pour elle
    return array_values(array_filter($out, fn($e) => !$creation || !$e['periode_fin'] || $creation <= $e['periode_fin']));
}

/** Dépôt trouvé dans les déclarations importées (ComptaZap ou fichier) pour une échéance : {le, montant, credit, rectificative, en_retard, formulaire} ou null. */
function tva_depot(array $e, array $decl, string $mois): ?array
{
    $trouves = array_filter($decl, function ($x) use ($e, $mois) {
        if (tva_famille($x['numero_formulaire']) !== $e['type']) {
            return false;
        }
        if ($e['type'] === 'CA3') {
            return tva_date($x['periode_fin']) === $e['periode_fin'];
        }
        $limite = tva_date($x['date_limite_depot']);
        $depot = tva_date($x['date_depot']);
        // Acompte, CA12 : la date limite du dépôt tombe ce mois-ci (à défaut, déposé ce mois-ci ou le précédent)
        return ($limite && substr($limite, 0, 7) === $mois) || (!$limite && $depot && substr($depot, 0, 7) >= tva_mois_plus($mois, -1) && substr($depot, 0, 7) <= $mois);
    });
    if (!$trouves) {
        return null;
    }
    $initiales = array_filter($trouves, fn($x) => !str_contains(mb_strtolower($x['type_depot']), 'rectificat'));
    $base = $initiales ?: $trouves;
    usort($base, fn($a, $b) => strcmp((string)tva_date($a['date_depot']), (string)tva_date($b['date_depot'])));
    $x = $base[0];
    $le = tva_date($x['date_depot']);
    return ['le' => $le, 'heure' => preg_match('/\d{2}:\d{2}/', $x['date_depot'], $h) ? $h[0] : '', 'montant' => $x['montant'], 'credit' => $x['is_credit'],
        'rectificative' => count($trouves) > count($initiales), 'en_retard' => $le !== null && $le > $e['date_limite'],
        'formulaire' => $x['numero_formulaire'], 'mode' => $x['mode_transmission'],
        'periode_debut' => $x['periode_debut'], 'periode_fin' => $x['periode_fin'], 'date_depot' => $x['date_depot'],
        'source' => $x['source'] ?? 'comptazap'];
}

// ---------- Suivi partagé ----------

function tva_suivi(): array
{
    return lire_json(tva_chemin('suivi.json'), []) + ['dossiers' => [], 'mois' => []];
}

/** Une modification d'un seul champ, sous verrou (jamais d'écrasement de ce que l'autre vient de changer ailleurs).
 *  $mois null : champ du dossier (remarque générale, qui par défaut, régime retenu, plus suivi). $avant : pour une remarque, le
 *  texte que la personne avait sous les yeux ; s'il a changé entre-temps, rien n'est écrit (409, avec le texte actuel).
 *  « depose » (mois) : déclaration cochée à la main, seulement pour un dossier saisi sans dépôt importé pour cette échéance. */
function tva_modifier(string $siren, ?string $mois, string $champ, $valeur, ?string $avant, array $moi): array
{
    $siren = preg_replace('/\D/', '', $siren);
    if (strlen($siren) !== 9) {
        arret(422, 'SIREN invalide.');
    }
    if ($mois !== null && !tva_valide_mois($mois)) {
        arret(422, 'Mois invalide.');
    }
    $permis = $mois === null ? ['remarque', 'qui', 'plus_suivi', 'regime'] : ['remarque', 'note', 'qui', 'statut', 'priorite', 'depose'];
    if (!in_array($champ, $permis, true)) {
        arret(422, 'Champ inconnu.');
    }
    if ($champ === 'depose') {
        return tva_cocher_depot($siren, $mois, (array)$valeur, $moi);
    }
    $valeur = match ($champ) {
        'remarque', 'note' => mb_substr(trim((string)$valeur), 0, TVA_TEXTE_MAX),
        'qui' => array_key_exists((string)$valeur, comptes_lire()) ? (string)$valeur : '',
        'statut' => array_key_exists((string)$valeur, TVA_STATUTS) ? (string)$valeur : 'a_faire',
        'priorite' => array_key_exists((string)$valeur, TVA_PRIORITES) ? (string)$valeur : 'normal',
        'plus_suivi' => (bool)$valeur,
        'regime' => array_key_exists((string)$valeur, TVA_REGIMES_FORCES) ? (string)$valeur : '',
    };
    return sous_verrou(function () use ($siren, $mois, $champ, $valeur, $avant, $moi) {
        $s = tva_suivi();
        $fiche = $mois === null ? ($s['dossiers'][$siren] ?? []) : ($s['mois'][$mois][$siren] ?? []);
        // Note du mois : une par personne (chacun n'écrit que la sienne : jamais de conflit entre deux personnes)
        $actuel = $champ === 'note' ? ($fiche['notes'][$moi['identifiant']] ?? null) : ($fiche[$champ] ?? null);
        $ancien = in_array($champ, ['remarque', 'note'], true) ? (string)($actuel['texte'] ?? '') : $actuel;
        if ($champ === 'remarque' && $avant !== null && trim($avant) !== $ancien) {
            arret(409, ($actuel['par'] ?? "Quelqu'un") . ' a modifié cette remarque entre-temps : relisez-la avant de la changer.',
                ['actuel' => $actuel]);
        }
        if ($ancien === $valeur) {
            return ['ok' => true, 'inchange' => true];
        }
        if ($champ === 'note') {
            $fiche['notes'][$moi['identifiant']] = ['texte' => $valeur, 'par' => $moi['nom'], 'le' => date('Y-m-d\TH:i')];
        } else {
            $fiche[$champ] = $champ === 'remarque' ? ['texte' => $valeur, 'par' => $moi['nom'], 'le' => date('Y-m-d\TH:i')] : $valeur;
        }
        $fiche['maj'] = ['par' => $moi['nom'], 'le' => date('Y-m-d\TH:i')];
        if ($mois === null) {
            $s['dossiers'][$siren] = $fiche;
        } else {
            $s['mois'][$mois][$siren] = $fiche;
        }
        ecrire_json(tva_chemin('suivi.json'), $s);
        tva_noter($moi, $siren, $mois, $champ, $ancien, $valeur);
        return ['ok' => true, 'valeur' => $champ === 'note' ? $fiche['notes'][$moi['identifiant']] : $fiche[$champ], 'maj' => $fiche['maj']];
    });
}

/** « Déclarée » cochée (ou décochée : date vide) à la main pour l'échéance $v['type'] du mois. Refusé pour un dossier de
 *  ComptaZap ou une échéance dont le dépôt est déjà dans les déclarations importées : là, c'est la donnée qui fait foi. */
function tva_cocher_depot(string $siren, string $mois, array $v, array $moi): array
{
    $type = (string)($v['type'] ?? '');
    $le = trim((string)($v['le'] ?? ''));
    if ($le !== '' && !lire_date($le)) {
        arret(422, 'Date de dépôt invalide.');
    }
    $donnees = tva_donnees();
    if (($donnees['obligations'][$siren]['source'] ?? '') !== 'manuel') {
        arret(409, 'Dossier de ComptaZap : « Déclarée » vient seulement de ComptaZap (le dépôt y sera vu au prochain import).');
    }
    $par_siren = [$siren => array_values(array_filter($donnees['declarations'], fn($x) => $x['siren'] === $siren))];
    $s = tva_suivi();
    $echeance = null;
    foreach (tva_echeances($donnees, $par_siren, $siren, $mois, (string)($s['dossiers'][$siren]['regime'] ?? '')) as [$e, $depot]) {
        if ($e['type'] === $type) {
            $echeance = [$e, $depot];
        }
    }
    if (!$echeance) {
        arret(422, 'Rien à déclarer de ce type ce mois-ci pour ce dossier.');
    }
    if ($echeance[1]) {
        arret(409, 'Ce dépôt est déjà dans les déclarations importées : il ne se coche pas à la main.');
    }
    return sous_verrou(function () use ($siren, $mois, $type, $le, $moi) {
        $s = tva_suivi();
        $fiche = $s['mois'][$mois][$siren] ?? [];
        $ancien = (string)($fiche['deposes'][$type]['le'] ?? '');
        if ($ancien === $le) {
            return ['ok' => true, 'inchange' => true];
        }
        if ($le === '') {
            unset($fiche['deposes'][$type]);
        } else {
            $fiche['deposes'][$type] = ['le' => $le, 'par' => $moi['nom'], 't' => date('Y-m-d\TH:i')];
        }
        $fiche['maj'] = ['par' => $moi['nom'], 'le' => date('Y-m-d\TH:i')];
        $s['mois'][$mois][$siren] = $fiche;
        ecrire_json(tva_chemin('suivi.json'), $s);
        tva_noter($moi, $siren, $mois, 'depose', $ancien === '' ? '' : "$type $ancien", $le === '' ? '' : "$type $le");
        return ['ok' => true];
    });
}

/** Une ligne du journal des modifications (data/tva/journal.jsonl). */
function tva_noter(array $moi, string $siren, ?string $mois, string $champ, $avant, $apres): void
{
    $ligne = json_encode(['t' => date('c'), 'par' => $moi['nom'], 'siren' => $siren, 'mois' => $mois, 'champ' => $champ,
        'avant' => $avant, 'apres' => $apres], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    @mkdir(tva_chemin(), 0770, true);
    file_put_contents(tva_chemin('journal.jsonl'), $ligne . "\n", FILE_APPEND | LOCK_EX);
}

/** Dernières modifications d'un dossier (la plus récente d'abord). */
function tva_journal(string $siren, int $n = 25): array
{
    $chemin = tva_chemin('journal.jsonl');
    if (!is_file($chemin)) {
        return [];
    }
    $out = [];
    foreach (array_reverse(file($chemin, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) as $l) {
        $x = json_decode($l, true);
        if (is_array($x) && ($x['siren'] ?? '') === $siren) {
            $out[] = $x;
            if (count($out) >= $n) {
                break;
            }
        }
    }
    return $out;
}

// ---------- Écran ----------

/** Portefeuille complet : dossiers de ComptaZap et dossiers saisis ou importés d'un fichier (portefeuille.php), avec toutes
 *  leurs déclarations. Un SIREN présent dans ComptaZap reste celui de ComptaZap. */
function tva_donnees(): array
{
    $cz = tva_comptazap();
    $pf = pf_lire();
    $obligations = [];
    foreach ($cz['obligations'] as $siren => $o) {
        $obligations[(string)$siren] = $o + ['source' => 'comptazap'];
    }
    foreach ($pf['dossiers'] as $siren => $d) {
        $siren = (string)$siren;
        $obligations[$siren] ??= ['siren' => $siren, 'nom' => (string)$d['nom'], 'rof' => '', 'regime' => PF_REGIMES[$d['regime']] ?? '',
            'regime_code' => (string)$d['regime'], 'jour' => $d['jour'] ?? null, 'date_creation' => '', 'activite' => (string)($d['activite'] ?? ''),
            'source' => 'manuel'];
    }
    $declarations = array_map(fn($x) => $x + ['source' => 'comptazap'], $cz['declarations']);
    foreach ($pf['declarations'] as $x) {
        $declarations[] = $x + ['source' => 'fichier'];
    }
    return ['sources' => $cz['sources'], 'obligations' => $obligations, 'declarations' => $declarations, 'paiements' => $cz['paiements'],
        'ignores' => $cz['ignores'], 'coordonnees' => $pf['coordonnees']];
}

/** Échéances d'un dossier pour le mois, avec le dépôt trouvé dans les déclarations importées (ComptaZap ou fichier). */
function tva_echeances(array $donnees, array $par_siren, string $siren, string $mois, string $force): array
{
    $o = $donnees['obligations'][$siren];
    $decl = $par_siren[$siren] ?? [];
    $regime = $force !== '' ? $force : (string)($o['regime_code'] ?? '');
    $attendues = tva_attendues($siren, $decl, ($o['source'] ?? '') === 'manuel' ? '' : (string)$o['regime'], $mois,
        tva_date($o['date_creation'] ?? '') ?? lire_date($o['date_creation'] ?? ''), $regime, isset($o['jour']) ? (int)$o['jour'] : null);
    $out = [];
    foreach ($attendues as $e) {
        if (!tva_ignore($donnees['ignores'], $siren, $e, $mois)) {  // rappel écarté dans ComptaZap
            $out[] = [$e, tva_depot($e, $decl, $mois)];
        }
    }
    return $out;
}

/** Lignes du mois $mois : une par déclaration attendue (dossier suivi ou non), avec son dépôt et son suivi ; et les dossiers
 *  du portefeuille sans rien à déposer ce mois-ci (franchise, réel simplifié hors échéance…), pour pouvoir forcer leur régime.
 *  « Déclarée » : le dépôt vu dans les déclarations importées (lecture seule) ; pour un dossier saisi sans déclaration
 *  importée, la case cochée à la main dans le suivi du mois. */
function tva_lignes(string $mois, ?string $aujourdhui = null): array
{
    $aujourdhui ??= aujourdhui();
    $donnees = tva_donnees();
    $suivi = tva_suivi();
    $par_siren = [];
    foreach ($donnees['declarations'] as $x) {
        $par_siren[$x['siren']][] = $x;
    }
    $lignes = $sans = [];
    foreach ($donnees['obligations'] as $siren => $o) {
        $siren = (string)$siren;
        $decl = $par_siren[$siren] ?? [];
        $nom = $o['nom'] !== '' ? $o['nom'] : (string)($decl ? end($decl)['client_name'] : $siren);
        $dossier = $suivi['dossiers'][$siren] ?? [];
        $fiche = $suivi['mois'][$mois][$siren] ?? [];
        $force = (string)($dossier['regime'] ?? '');
        $coord = $donnees['coordonnees'][$siren] ?? [];
        $commun = ['siren' => $siren, 'nom' => $nom, 'regime' => (string)$o['regime'], 'source' => $o['source'], 'force' => $force,
            'plus_suivi' => !empty($dossier['plus_suivi']), 'remarque_dossier' => $dossier['remarque'] ?? null,
            'email' => (string)($coord['email'] ?? ''), 'lien' => (string)($coord['lien'] ?? '')];
        $echeances = tva_echeances($donnees, $par_siren, $siren, $mois, $force);
        if (!$echeances) {
            $sans[] = $commun;
        }
        foreach ($echeances as [$e, $depot]) {
            $manuel = $o['source'] === 'manuel' && !$depot;  // « Déclarée » cochable à la main
            if ($manuel && ($m = $fiche['deposes'][$e['type']] ?? null)) {
                $depot = ['le' => $m['le'], 'heure' => '', 'montant' => null, 'credit' => false, 'rectificative' => false,
                    'en_retard' => $m['le'] > $e['date_limite'], 'formulaire' => '', 'mode' => 'coché à la main par ' . $m['par'], 'source' => 'manuel',
                    'periode_debut' => '', 'periode_fin' => '', 'date_depot' => ''];
            }
            $jours = jours_entre($aujourdhui, $e['date_limite']);
            $travail = TVA_ANCIENS_STATUTS[$fiche['statut'] ?? ''] ?? ($fiche['statut'] ?? 'a_faire');
            $fait = (bool)$depot;
            $depose = !$fait && $travail === 'depose';
            $lignes[] = $commun + ['cle' => "$siren:{$e['type']}", 'type' => $e['type'],
                'libelle' => $e['libelle'], 'date_limite' => $e['date_limite'], 'jours' => $jours, 'depot' => $depot, 'manuel' => $manuel,
                'alerte' => $depot ? ($depot['en_retard'] ? 'deposee_en_retard' : null) : ($depose ? null : ($jours < 0 ? 'retard' : ($jours <= 3 ? 'bientot' : null))),
                'statut' => $depot ? 'declare' : $travail, 'statut_travail' => $travail, 'fait' => $fait, 'depose' => $depose,
                'qui' => $fiche['qui'] ?? ($dossier['qui'] ?? ''), 'qui_mois' => $fiche['qui'] ?? null, 'priorite' => $fiche['priorite'] ?? 'normal',
                'remarque' => $fiche['remarque'] ?? null, 'notes' => (object)array_filter($fiche['notes'] ?? [], fn($n) => ($n['texte'] ?? '') !== ''),
                'maj' => $fiche['maj'] ?? null];
        }
    }
    $rang = ['urgent' => 0, 'normal' => 1, 'attendre' => 2];
    usort($lignes, fn($a, $b) => [$a['fait'] || $a['depose'], $rang[$a['priorite']] ?? 1, $a['date_limite'], $a['nom']]
        <=> [$b['fait'] || $b['depose'], $rang[$b['priorite']] ?? 1, $b['date_limite'], $b['nom']]);
    usort($sans, fn($a, $b) => strcmp($a['nom'], $b['nom']));
    return [$lignes, $donnees, $sans];
}

/** Fiche d'un dossier : déclarations (les plus récentes d'abord), ce qu'il doit encore (paiements), coordonnées, réglages. */
function tva_dossier(string $siren): array
{
    $siren = preg_replace('/\D/', '', $siren);
    $donnees = tva_donnees();
    $o = $donnees['obligations'][$siren] ?? null;
    if (!$o) {
        arret(404, 'Dossier introuvable.');
    }
    $decl = array_values(array_filter($donnees['declarations'], fn($x) => $x['siren'] === $siren));
    usort($decl, fn($a, $b) => strcmp((string)tva_date($b['periode_fin']) . tva_date($b['date_depot']), (string)tva_date($a['periode_fin']) . tva_date($a['date_depot'])));
    $dus = array_values(array_filter($donnees['paiements'], fn($x) => $x['siren'] === $siren && ($x['solde'] ?? 0) > 0));
    $s = tva_suivi();
    return ['siren' => $siren, 'nom' => $o['nom'] !== '' ? $o['nom'] : ($decl[0]['client_name'] ?? $siren), 'regime' => $o['regime'] ?? '',
        'regime_code' => $o['regime_code'] ?? '', 'jour' => $o['jour'] ?? null, 'source' => $o['source'],
        'activite' => $o['activite'] ?? '', 'date_creation' => $o['date_creation'] ?? '', 'suivi' => $s['dossiers'][$siren] ?? (object)[],
        'coordonnees' => (object)($donnees['coordonnees'][$siren] ?? []),
        'declarations' => array_slice(array_map(fn($x) => ['formulaire' => $x['numero_formulaire'], 'periode' => trim($x['periode_debut'] . ' – ' . $x['periode_fin'], ' –'),
            'depot' => tva_date($x['date_depot']), 'limite' => tva_date($x['date_limite_depot']), 'montant' => $x['montant'], 'credit' => $x['is_credit'],
            'type_depot' => $x['type_depot'], 'periode_debut' => $x['periode_debut'], 'periode_fin' => $x['periode_fin'],
            'date_depot' => $x['date_depot'], 'source' => $x['source']], $decl), 0, 24),
        'dus' => array_map(fn($x) => ['reference' => $x['dette_reference'], 'limite' => tva_date($x['dette_date_limite']), 'solde' => $x['solde']], $dus),
        'journal' => tva_journal($siren)];
}

// ---------- PDF des déclarations : la sauvegarde de ComptaZap dans SharePoint (facultatif) ----------
// Réglage « pdf_sharepoint » : adresse web du dossier où ComptaZap sauvegarde ses dossiers clients. Rangement de ComptaZap :
// « NOM - SIREN › Fiscal › Déclarations TVA » (ou « NOM - SIREN › TVA Declarations » pour les plus anciens), fichiers
// « …-3310CA3-Déclaration initiale-01_10_2026-31_10_2026-12_11_2026 10_00_00.pdf ».
const TVA_SP_SOUS = ['Fiscal/Déclarations TVA', 'TVA Declarations'];

/** Dossiers clients de la sauvegarde, par SIREN (gardés une heure : une seule lecture de la liste pour tous les clics). */
function tva_dossiers_pdf(CompteMicrosoft $c, bool $rafraichir = false): array
{
    $adresse = rtrim(reglage('pdf_sharepoint'), '/');
    $chemin = tva_chemin('sharepoint-pdf.json');
    $cache = lire_json($chemin, []);
    if (!$rafraichir && ($cache['adresse'] ?? '') === $adresse && isset($cache['le'], $cache['drive'], $cache['dossiers']) && time() - (int)$cache['le'] < 3600) {
        return $cache + ['neuf' => false];
    }
    // Dossier retrouvé par son adresse (API « shares » de Microsoft Graph), avec ou sans les espaces encodés
    $racine = null;
    foreach (array_unique([$adresse, str_replace('%3A', ':', implode('/', array_map('rawurlencode', explode('/', $adresse))))]) as $a) {
        $r = $c->lire('/shares/u!' . rtrim(strtr(base64_encode($a), '+/', '-_'), '=') . '/driveItem', ['$select' => 'id,name,folder,parentReference']);
        if ($r && isset($r['folder'], $r['parentReference']['driveId'])) {
            $racine = $r;
            break;
        }
    }
    if (!$racine) {
        arret(404, 'Dossier des PDF introuvable dans SharePoint (réglage « pdf_sharepoint ») : votre compte Microsoft y a-t-il accès ?');
    }
    $drive = $racine['parentReference']['driveId'];
    $dossiers = [];
    foreach ($c->pages("/drives/$drive/items/{$racine['id']}/children", ['$select' => 'id,name,folder', '$top' => '999'], 20000) as $e) {
        if (isset($e['folder']) && preg_match('/(\d{3}\s?\d{3}\s?\d{3})\s*$/', (string)$e['name'], $m)) {
            $dossiers[str_replace(' ', '', $m[1])][] = $e['id'];
        }
    }
    $cache = ['adresse' => $adresse, 'le' => time(), 'drive' => $drive, 'dossiers' => $dossiers];
    @mkdir(tva_chemin(), 0770, true);
    ecrire_json($chemin, $cache);
    return $cache + ['neuf' => true];
}

/** Adresse SharePoint du PDF d'une déclaration (formulaire + période ; à dépôt égal, la déclaration initiale). */
function tva_pdf(CompteMicrosoft $c, string $siren, string $formulaire, string $debut, string $fin, string $depot): array
{
    if (reglage('pdf_sharepoint') === '') {
        arret(409, 'PDF des déclarations non configurés (réglage « pdf_sharepoint » : dossier SharePoint de la sauvegarde ComptaZap).');
    }
    $siren = preg_replace('/\D/', '', $siren);
    $jma = fn(string $t) => ($x = tva_date($t)) ? implode('_', array_reverse(explode('-', $x))) : '';
    [$deb, $fi, $dep] = [$jma($debut), $jma($fin), $jma($depot)];
    if (strlen($siren) !== 9 || $deb === '' || $fi === '') {
        arret(422, 'Déclaration inconnue.');
    }
    $form = preg_replace('/[^A-Za-z0-9]/', '', $formulaire);
    $d = tva_dossiers_pdf($c);
    if (!isset($d['dossiers'][$siren]) && !$d['neuf']) {
        $d = tva_dossiers_pdf($c, true);  // dossier créé depuis la dernière lecture
    }
    if (!isset($d['dossiers'][$siren])) {
        arret(404, "Pas de dossier pour le SIREN $siren dans la sauvegarde SharePoint (ComptaZap ne l'a pas encore sauvegardé).");
    }
    $meilleur = null;
    $score = -1;
    foreach ($d['dossiers'][$siren] as $id) {
        foreach (TVA_SP_SOUS as $sous) {
            $chemin = implode('/', array_map('rawurlencode', explode('/', $sous)));
            foreach ($c->pages("/drives/{$d['drive']}/items/$id:/$chemin:/children", ['$select' => 'name,webUrl,file', '$top' => '999'], 3000) as $f) {
                $nom = (string)($f['name'] ?? '');
                if (!isset($f['file']) || !str_ends_with(mb_strtolower($nom), '.pdf') || !str_contains($nom, "-$deb-$fi-")) {
                    continue;
                }
                $points = ($form !== '' && str_contains($nom, "-$form-") ? 4 : 0) + ($dep !== '' && str_contains($nom, "-$deb-$fi-$dep") ? 2 : 0)
                    + (stripos($nom, 'initiale') !== false ? 1 : 0);
                if ($points > $score) {
                    [$meilleur, $score] = [$f, $points];
                }
            }
        }
    }
    if (!$meilleur) {
        arret(404, 'PDF de cette déclaration introuvable dans la sauvegarde SharePoint : ComptaZap ne l\'a pas encore envoyé.');
    }
    return ['url' => $meilleur['webUrl'], 'nom' => $meilleur['name']];
}
