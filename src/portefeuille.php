<?php
/**
 * Portefeuille sans ComptaZap : dossiers saisis à la main ou importés d'un fichier (CSV, ou tableau copié depuis Excel), et
 * déclarations passées importées de la même façon. Tout est dans data/tva/manuel.json.
 *
 * Un dossier saisi a un régime (CA3 mensuelle, CA3 trimestrielle, réel simplifié, rien à déclarer) et, s'il le faut, son jour
 * limite habituel : sans déclaration passée, l'échéance vient de là. Ses déclarations importées font foi comme celles de
 * ComptaZap (« Déclarée » en lecture seule) ; sans elles, « Déclarée » se coche à la main dans le suivi du mois.
 * Un dossier présent dans ComptaZap reste celui de ComptaZap (son régime se corrige dans sa fiche).
 *
 * Coordonnées de chaque dossier, de ComptaZap ou non (contact, e-mail, téléphone, lien vers le dossier dans le logiciel
 * comptable) : saisies dans la fiche ou importées avec le fichier de dossiers.
 */
declare(strict_types=1);

const PF_MAX_LIGNES = 5000;
const PF_COORDONNEES = ['contact', 'email', 'telephone', 'lien'];
const PF_REGIMES = ['CA3' => 'CA3 mensuelle', 'CA3T' => 'CA3 trimestrielle', 'RSI' => 'Réel simplifié (acomptes + CA12)', 'aucun' => 'Rien à déclarer'];

/** Colonnes reconnues : [champ, en-tête du modèle, autres intitulés acceptés]. */
const PF_COLONNES = [
    'dossiers' => [
        ['siren', 'SIREN', ['siret', 'numero siren']],
        ['nom', 'Dossier', ['nom', 'societe', 'raison sociale', 'denomination', 'client', 'entreprise']],
        ['regime', 'Régime TVA', ['regime', 'regime de tva', 'tva', 'periodicite']],
        ['jour', 'Jour limite', ['jour', 'jour de depot', 'jour limite de depot', 'echeance']],
        ['activite', 'Activité', ['activite principale', 'secteur']],
        ['qui', 'Suivi par', ['collaborateur', 'responsable', 'qui']],
        ['contact', 'Contact', ['interlocuteur', 'dirigeant', 'nom du contact']],
        ['email', 'E-mail', ['email', 'mail', 'courriel', 'adresse mail', 'adresse e-mail', 'adresse email']],
        ['telephone', 'Téléphone', ['tel', 'portable', 'mobile', 'numero de telephone']],
        ['lien', 'Lien', ['lien du dossier', 'url', 'lien pennylane', 'adresse du dossier']],
    ],
    'declarations' => [
        ['siren', 'SIREN', ['siret']],
        ['formulaire', 'Formulaire', ['declaration', 'type', 'numero formulaire']],
        ['debut', 'Début de période', ['debut', 'periode debut', 'du']],
        ['fin', 'Fin de période', ['fin', 'periode fin', 'au']],
        ['limite', 'Date limite', ['limite', 'date limite de depot', 'echeance']],
        ['depot', 'Date de dépôt', ['depot', 'deposee le', 'date depot']],
        ['montant', 'Montant', ['montant a payer', 'net a payer', 'total']],
        ['credit', 'Crédit', ['credit de tva']],
    ],
];

function pf_lire(): array
{
    return lire_json(tva_chemin('manuel.json'), []) + ['dossiers' => [], 'declarations' => [], 'coordonnees' => []];
}

/** « réel simplifié », « RSI », « CA12 », « trimestrielle », « franchise »… -> code de PF_REGIMES (null si illisible). */
function pf_regime(string $texte): ?string
{
    $t = strtolower(trim(preg_replace('/[^a-z0-9]+/i', ' ', sans_accents($texte))));
    return match (true) {
        $t === '' => null,
        str_contains($t, 'trim') || $t === 'ca3t' => 'CA3T',
        str_contains($t, 'simplif') || $t === 'rsi' || str_contains($t, 'ca12') => 'RSI',
        str_contains($t, 'franchise') || str_contains($t, 'aucun') || str_contains($t, 'non assujetti') || str_contains($t, 'exon') || $t === 'non' => 'aucun',
        str_contains($t, 'ca3') || str_contains($t, 'mens') || str_contains($t, 'normal') || str_contains($t, 'mini') => 'CA3',
        default => null,
    };
}

/** « 21/10/2026 », « 21/10/26 », « 2026-10-21 » -> « 21/10/2026 » (format des déclarations) ; null sinon. */
function pf_date(string $texte): ?string
{
    $t = trim($texte);
    if (preg_match('#^(\d{4})-(\d{1,2})-(\d{1,2})#', $t, $m)) {
        [$a, $mo, $j] = [(int)$m[1], (int)$m[2], (int)$m[3]];
    } elseif (preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{2}|\d{4})(\s|$)#', $t, $m)) {
        [$j, $mo, $a] = [(int)$m[1], (int)$m[2], (int)$m[3] < 100 ? 2000 + (int)$m[3] : (int)$m[3]];
    } else {
        return null;
    }
    return checkdate($mo, $j, $a) ? sprintf('%02d/%02d/%04d', $j, $mo, $a) : null;
}

/** « 1 234,56 », « -310 », « 1234.5 € » -> nombre ; null si vide ou illisible. */
function pf_montant(string $texte): ?float
{
    $s = str_replace(['€', ' ', "\u{a0}", "\u{202f}"], '', trim($texte));
    if (str_contains($s, ',') && str_contains($s, '.')) {
        $s = strrpos($s, ',') > strrpos($s, '.') ? str_replace('.', '', $s) : str_replace(',', '', $s);
    }
    $s = str_replace(',', '.', $s);
    return is_numeric($s) ? round((float)$s, 2) : null;
}

function pf_cle(string $t): string
{
    return trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower(sans_accents($t))));
}

/** Texte reçu (fichier CSV, ou cellules copiées depuis Excel) -> lignes. Séparateur deviné sur l'en-tête : tabulation,
 *  point-virgule ou virgule. Excel enregistre souvent ses CSV en Windows-1252 : converti en UTF-8. */
function pf_tableau(string $texte): array
{
    $texte = str_starts_with($texte, "\xEF\xBB\xBF") ? substr($texte, 3) : $texte;
    $texte = mb_check_encoding($texte, 'UTF-8') ? $texte : (string)mb_convert_encoding($texte, 'UTF-8', 'Windows-1252');
    $texte = str_replace(["\r\n", "\r"], "\n", $texte);
    $premiere = preg_replace('/"[^"]*"/', '', strtok($texte, "\n") ?: '');
    $compte = ["\t" => substr_count($premiere, "\t"), ';' => substr_count($premiere, ';'), ',' => substr_count($premiere, ',')];
    arsort($compte);
    $f = fopen('php://temp', 'r+');
    fwrite($f, $texte);
    rewind($f);
    $lignes = [];
    while (($l = fgetcsv($f, null, array_key_first($compte), '"', '')) !== false && count($lignes) <= PF_MAX_LIGNES) {
        $lignes[] = $l === [null] ? [] : array_map(fn($x) => trim((string)$x), $l);  // ligne vide gardée : numéros du fichier
    }
    fclose($f);
    return $lignes;
}

/** Coordonnées saisies ou importées -> [champ => valeur] propres ; une valeur fausse donne un message (jamais gardée). */
function pf_coordonnees_propres(array $d, array &$erreurs): array
{
    $c = [];
    foreach (PF_COORDONNEES as $k) {
        $c[$k] = mb_substr(trim((string)($d[$k] ?? '')), 0, $k === 'lien' ? 500 : 200);
    }
    if ($c['email'] !== '' && !filter_var($c['email'], FILTER_VALIDATE_EMAIL)) {
        $erreurs['email'] = "Adresse e-mail « {$c['email']} » invalide.";
        $c['email'] = '';
    }
    if ($c['lien'] !== '' && !preg_match('#^https?://#i', $c['lien'])) {
        $erreurs['lien'] = 'Le lien doit commencer par https://';
        $c['lien'] = '';
    }
    return $c;
}

/** Personne de l'équipe d'après « claire », « Claire Moreau » ou « Claire » (un seul compte possible) ; null sinon. */
function pf_personne(string $texte): ?string
{
    $t = pf_cle($texte);
    if ($t === '') {
        return null;
    }
    $trouves = [];
    foreach (comptes_noms() as $id => $nom) {
        if ($t === pf_cle($id) || $t === pf_cle($nom) || $t === pf_cle(explode(' ', $nom)[0])) {
            $trouves[] = $id;
        }
    }
    return count(array_unique($trouves)) === 1 ? $trouves[0] : null;
}

/**
 * Import d'un fichier de dossiers ou de déclarations. Toujours en deux temps : aperçu ($appliquer false, rien n'est écrit),
 * puis import. Une ligne fausse est signalée avec son numéro et laissée de côté, jamais devinée. Un dossier déjà saisi est
 * mis à jour (une case vide ne vide rien) ; une déclaration déjà importée n'est gardée qu'une fois.
 */
function pf_importer(array $moi, string $type, string $texte, bool $appliquer): array
{
    if (!isset(PF_COLONNES[$type])) {
        arret(422, 'Type d\'import inconnu.');
    }
    $lignes = pf_tableau($texte);
    if (count($lignes) < 2) {
        arret(422, 'Fichier vide : il faut une ligne d\'en-têtes puis une ligne par ' . ($type === 'dossiers' ? 'dossier.' : 'déclaration.'));
    }
    // En-têtes -> champs
    $intitules = [];
    foreach (PF_COLONNES[$type] as [$champ, $entete, $autres]) {
        foreach (array_merge([$entete, $champ], $autres) as $x) {
            $intitules[pf_cle($x)] ??= $champ;
        }
    }
    $colonnes = $ignorees = [];
    foreach ($lignes[0] as $i => $e) {
        $champ = $intitules[pf_cle($e)] ?? null;
        if ($champ !== null && !in_array($champ, $colonnes, true)) {
            $colonnes[$i] = $champ;
        } elseif (trim($e) !== '') {
            $ignorees[] = $e;
        }
    }
    $obligatoires = $type === 'dossiers' ? ['siren', 'nom', 'regime'] : ['siren', 'formulaire', 'depot'];
    if ($manque = array_diff($obligatoires, $colonnes)) {
        $noms = array_column(PF_COLONNES[$type], 1, 0);
        arret(422, 'Colonnes obligatoires absentes : ' . implode(', ', array_map(fn($c) => "« {$noms[$c]} »", $manque)) . '.');
    }
    $cz = tva_comptazap()['obligations'];
    $pf = pf_lire();
    $erreurs = $avertissements = $retenues = [];
    foreach (array_slice($lignes, 1, PF_MAX_LIGNES, true) as $n => $l) {
        if (!$l || implode('', $l) === '') {
            continue;
        }
        $v = [];
        foreach ($colonnes as $i => $champ) {
            $v[$champ] = (string)($l[$i] ?? '');
        }
        $num = $n + 1;  // numéro de ligne du fichier (en-têtes = ligne 1)
        $siren = preg_replace('/\D/', '', $v['siren']);
        if (strlen($siren) === 14) {
            $siren = substr($siren, 0, 9);  // SIRET : le SIREN en tête
        }
        if (strlen($siren) !== 9) {
            $erreurs[] = ['ligne' => $num, 'message' => 'SIREN illisible (9 chiffres).'];
            continue;
        }
        if ($type === 'dossiers') {
            $regime = pf_regime($v['regime']);
            $jour = trim($v['jour'] ?? '');
            $refus = [];
            $coord = pf_coordonnees_propres($v, $refus);
            foreach ($refus as $m) {
                $avertissements[] = ['ligne' => $num, 'message' => "$m Laissée vide."];
            }
            if (isset($cz[$siren])) {
                if (array_filter($coord)) {
                    $retenues[$siren] = ['cz' => true, 'coord' => $coord];
                    $avertissements[] = ['ligne' => $num, 'message' => "{$cz[$siren]['nom']} vient de ComptaZap : seules ses coordonnées sont reprises."];
                } else {
                    $avertissements[] = ['ligne' => $num, 'message' => "{$cz[$siren]['nom']} vient déjà de ComptaZap : ligne ignorée."];
                }
            } elseif (mb_substr(trim($v['nom']), 0, 200) === '') {
                $erreurs[] = ['ligne' => $num, 'message' => 'Nom du dossier vide.'];
            } elseif ($regime === null) {
                $erreurs[] = ['ligne' => $num, 'message' => "Régime « {$v['regime']} » inconnu (CA3, CA3 trimestrielle, réel simplifié ou franchise)."];
            } elseif ($jour !== '' && (!ctype_digit($jour) || (int)$jour < 1 || (int)$jour > 31)) {
                $erreurs[] = ['ligne' => $num, 'message' => "Jour limite « $jour » : un nombre de 1 à 31."];
            } else {
                $qui = trim($v['qui'] ?? '') === '' ? null : pf_personne($v['qui']);
                if (trim($v['qui'] ?? '') !== '' && $qui === null) {
                    $avertissements[] = ['ligne' => $num, 'message' => "« {$v['qui']} » n'est pas un compte de l'équipe : suivi par personne."];
                }
                $retenues[$siren] = ['nom' => mb_substr(trim($v['nom']), 0, 200), 'regime' => $regime, 'jour' => $jour === '' ? null : (int)$jour,
                    'activite' => mb_substr(trim($v['activite'] ?? ''), 0, 200), 'qui' => $qui, 'coord' => $coord];
            }
            continue;
        }
        $famille = tva_famille(match (pf_cle($v['formulaire'])) { 'acompte' => '3514', 'ca12' => '3517', default => $v['formulaire'] });
        [$debut, $fin, $limite, $depot] = [pf_date($v['debut'] ?? ''), pf_date($v['fin'] ?? ''), pf_date($v['limite'] ?? ''), pf_date($v['depot'])];
        if ($famille === '') {
            $erreurs[] = ['ligne' => $num, 'message' => "Formulaire « {$v['formulaire']} » inconnu (CA3, 3514, CA12)."];
        } elseif (!$depot) {
            $erreurs[] = ['ligne' => $num, 'message' => 'Date de dépôt obligatoire (jj/mm/aaaa).'];
        } elseif ($famille === 'CA3' && !$fin) {
            // Une CA3 se retrouve par sa période ; un acompte ou une CA12, par sa date limite (ou de dépôt)
            $erreurs[] = ['ligne' => $num, 'message' => 'CA3 : fin de période obligatoire (jj/mm/aaaa).'];
        } else {
            $form = ['CA3' => '3310CA3', 'ACOMPTE' => '3514', 'CA12' => '3517SCA12'][$famille];
            $x = ['siren' => $siren, 'rof' => '', 'client_name' => '', 'periode_debut' => $debut ?? '', 'periode_fin' => $fin ?? '', 'regime' => '',
                'type_depot' => 'Déclaration initiale', 'mode_transmission' => '', 'date_depot' => $depot, 'date_limite_depot' => $limite ?? '',
                'montant' => pf_montant($v['montant'] ?? ''), 'is_credit' => in_array(pf_cle($v['credit'] ?? ''), ['oui', 'o', 'x', '1', 'credit', 'yes'], true),
                'numero_formulaire' => $form];
            $retenues[implode('|', [$siren, $form, $x['periode_debut'], $x['periode_fin'], $depot])] = $x;
            if (!isset($cz[$siren]) && !isset($pf['dossiers'][$siren])) {
                $avertissements[] = ['ligne' => $num, 'message' => "SIREN $siren : aucun dossier, déclaration gardée pour le jour où il sera ajouté."];
            }
        }
    }
    $nouveaux = $type === 'dossiers' ? count(array_diff_key(array_filter($retenues, fn($r) => empty($r['cz'])), $pf['dossiers']))
        : count(array_diff_key($retenues, $pf['declarations']));
    $rapport = ['colonnes' => array_values($colonnes), 'ignorees' => $ignorees, 'retenues' => count($retenues), 'nouveaux' => $nouveaux,
        'mis_a_jour' => count($retenues) - $nouveaux, 'erreurs' => array_slice($erreurs, 0, 200), 'avertissements' => array_slice($avertissements, 0, 200),
        'applique' => false];
    if (!$appliquer || !$retenues) {
        return $rapport;
    }
    sous_verrou(function () use ($type, $retenues, $moi) {
        $pf = pf_lire();
        if ($type === 'declarations') {
            $pf['declarations'] = $retenues + $pf['declarations'];
        } else {
            $s = tva_suivi();
            foreach ($retenues as $siren => $r) {
                $siren = (string)$siren;
                // Coordonnées : une case vide du fichier ne vide pas ce qui est déjà saisi
                $pf['coordonnees'][$siren] = array_filter($r['coord'], fn($x) => $x !== '') + ($pf['coordonnees'][$siren] ?? []);
                if (!empty($r['cz'])) {
                    continue;
                }
                $ancien = $pf['dossiers'][$siren] ?? [];
                $pf['dossiers'][$siren] = ['nom' => $r['nom'], 'regime' => $r['regime'], 'jour' => $r['jour'] ?? ($ancien['jour'] ?? null),
                    'activite' => $r['activite'] !== '' ? $r['activite'] : ($ancien['activite'] ?? ''),
                    'cree_le' => $ancien['cree_le'] ?? date('Y-m-d'), 'maj' => ['par' => $moi['nom'], 'le' => maintenant_minutes()]];
                if ($r['qui'] !== null) {
                    $s['dossiers'][$siren]['qui'] = $r['qui'];
                }
            }
            ecrire_json(tva_chemin('suivi.json'), $s);
        }
        ecrire_json(tva_chemin('manuel.json'), $pf);
    });
    return ['applique' => true] + $rapport;
}

/** Dossier saisi à la main : création ou modification (formulaire « Nouveau dossier » / fiche). */
function pf_enregistrer(array $moi, array $d): array
{
    $siren = preg_replace('/\D/', '', (string)($d['siren'] ?? ''));
    $nom = mb_substr(trim((string)($d['nom'] ?? '')), 0, 200);
    $regime = (string)($d['regime'] ?? '');
    $jour = trim((string)($d['jour'] ?? ''));
    $champs = [];
    if (strlen($siren) !== 9) {
        $champs['siren'] = 'SIREN : 9 chiffres.';
    }
    if ($nom === '') {
        $champs['nom'] = 'Nom du dossier obligatoire.';
    }
    if (!isset(PF_REGIMES[$regime])) {
        $champs['regime'] = 'Choisissez un régime.';
    }
    if ($jour !== '' && (!ctype_digit($jour) || (int)$jour < 1 || (int)$jour > 31)) {
        $champs['jour'] = 'Un jour de 1 à 31 (vide : d\'après les déclarations passées, sinon le 24).';
    }
    $coord = pf_coordonnees_propres($d, $champs);
    if ($champs) {
        throw new ErreurSaisie($champs);
    }
    if (isset(tva_comptazap()['obligations'][$siren])) {
        arret(409, 'Ce dossier vient de ComptaZap : son régime se corrige dans sa fiche (« Régime retenu »).');
    }
    return sous_verrou(function () use ($moi, $siren, $nom, $regime, $jour, $d, $coord) {
        $pf = pf_lire();
        $nouveau = !isset($pf['dossiers'][$siren]);
        if ($nouveau && !empty($d['modification'])) {
            arret(404, 'Ce dossier n\'existe plus.');
        }
        $pf['dossiers'][$siren] = ['nom' => $nom, 'regime' => $regime, 'jour' => $jour === '' ? null : (int)$jour,
            'activite' => mb_substr(trim((string)($d['activite'] ?? '')), 0, 200),
            'cree_le' => $pf['dossiers'][$siren]['cree_le'] ?? date('Y-m-d'), 'maj' => ['par' => $moi['nom'], 'le' => maintenant_minutes()]];
        $pf['coordonnees'][$siren] = array_filter($coord, fn($x) => $x !== '');
        ecrire_json(tva_chemin('manuel.json'), $pf);
        tva_noter($moi, $siren, null, $nouveau ? 'dossier_cree' : 'dossier', '', "$nom · " . PF_REGIMES[$regime] . ($jour !== '' ? " · le $jour" : ''));
        return ['ok' => true, 'nouveau' => $nouveau, 'siren' => $siren];
    });
}

/** Coordonnées d'un dossier (de ComptaZap ou saisi) : contact, e-mail, téléphone, lien. Tout le formulaire d'un coup. */
function pf_coordonnees(array $moi, string $siren, array $d): array
{
    $siren = preg_replace('/\D/', '', $siren);
    if (!isset(tva_donnees()['obligations'][$siren])) {
        arret(404, 'Dossier introuvable.');
    }
    $erreurs = [];
    $coord = pf_coordonnees_propres($d, $erreurs);
    if ($erreurs) {
        throw new ErreurSaisie($erreurs);
    }
    return sous_verrou(function () use ($moi, $siren, $coord) {
        $pf = pf_lire();
        $avant = $pf['coordonnees'][$siren] ?? [];
        $pf['coordonnees'][$siren] = array_filter($coord, fn($x) => $x !== '');
        if ($avant == $pf['coordonnees'][$siren]) {
            return ['ok' => true, 'inchange' => true];
        }
        ecrire_json(tva_chemin('manuel.json'), $pf);
        tva_noter($moi, $siren, null, 'coordonnees', implode(' · ', $avant), implode(' · ', $pf['coordonnees'][$siren]));
        return ['ok' => true, 'coordonnees' => (object)$pf['coordonnees'][$siren]];
    });
}

/** Retire un dossier saisi (son suivi et ses déclarations importées restent, au cas où il reviendrait). */
function pf_supprimer(array $moi, string $siren): array
{
    $siren = preg_replace('/\D/', '', $siren);
    return sous_verrou(function () use ($moi, $siren) {
        $pf = pf_lire();
        if (!isset($pf['dossiers'][$siren])) {
            arret(404, 'Dossier saisi introuvable.');
        }
        $nom = $pf['dossiers'][$siren]['nom'];
        unset($pf['dossiers'][$siren]);
        ecrire_json(tva_chemin('manuel.json'), $pf);
        tva_noter($moi, $siren, null, 'dossier_retire', $nom, '');
        return ['ok' => true];
    });
}

/** État des sources (Paramètres) : ComptaZap importé ou non, dossiers saisis, déclarations importées. */
function pf_sources(): array
{
    $cz = tva_comptazap();
    $pf = pf_lire();
    return ['comptazap' => ['imports' => $cz['sources'], 'dossiers' => count($cz['obligations']), 'declarations' => count($cz['declarations'])],
        'manuel' => ['dossiers' => count(array_diff_key($pf['dossiers'], $cz['obligations'])), 'declarations' => count($pf['declarations'])]];
}
