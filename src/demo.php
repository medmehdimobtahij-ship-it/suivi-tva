<?php
/**
 * Mode démo (DEMO=1, demo.bat / demo.sh) : le Suivi TVA tourne hors ligne avec des données FICTIVES.
 *
 *   - data-demo/ est rempli au premier lancement de la journée : compte « demo » / « demo » (Alice), une collègue de travail
 *     fictive (Karim), une vingtaine de dossiers de tous les régimes, quinze mois de déclarations passées (elles fixent le jour
 *     limite habituel de chaque dossier), le suivi du mois et son journal. Tout est calculé à partir d'aujourd'hui : le mois
 *     affiché a toujours des dossiers déposés, en retard, à faire bientôt ;
 *   - Microsoft n'est jamais appelé (http() refuse toute sortie réseau, microsoft.php), l'import ComptaZap et le changement de
 *     mot de passe répondent par un message clair.
 * Toutes les sociétés, personnes et numéros SIREN ci-dessous sont inventés (SIREN en 000…, jamais attribués par l'INSEE).
 */
declare(strict_types=1);

const DEMO_IDENTIFIANT = 'demo';
const DEMO_NOM = 'Alice Martin';
const DEMO_COLLEGUE = 'karim';
const DEMO_COLLEGUE_NOM = 'Karim Benali';

/** SIREN fictif mais valide (clé de Luhn) : préfixe 000. */
function demo_siren(int $n): string
{
    $base = sprintf('000%05d', $n);
    for ($cle = 0; $cle < 10; $cle++) {
        $s = $base . $cle;
        $somme = 0;
        foreach (str_split($s) as $i => $c) {
            $v = (int)$c * ($i % 2 ? 2 : 1);
            $somme += $v > 9 ? $v - 9 : $v;
        }
        if ($somme % 10 === 0) {
            return $s;
        }
    }
    return '';
}

/** Supprime le contenu d'un dossier de données de démo (jamais un autre dossier). */
function demo_vider(string $dossier): void
{
    if (!is_dir($dossier) || !str_contains(basename($dossier), 'demo')) {
        return;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dossier, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        if ($f->getFilename() !== '.verrou') {  // le verrou est tenu pendant le ménage
            $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
    }
}

/** Remplit data-demo/ (premier lancement, ou premier lancement de la journée : les dates suivent toujours aujourd'hui).
 *  Ne fait rien hors du mode démo. */
function demo_initialiser(bool $forcer = false): bool
{
    $a_jour = fn() => (lire_json(chemin_data('demo.json'), [])['le'] ?? '') === aujourdhui() && is_file(chemin_data('comptes.json'));
    if (!MODE_DEMO || (!$forcer && $a_jour())) {
        return false;
    }
    return sous_verrou(function () use ($forcer, $a_jour) {
        if (!$forcer && $a_jour()) {
            return false;  // une autre requête vient de le faire
        }
        demo_vider(DATA);
        ecrire_json(chemin_data('comptes.json'), [
            DEMO_IDENTIFIANT => ['nom' => DEMO_NOM, 'hash' => password_hash('demo', PASSWORD_DEFAULT)],
            DEMO_COLLEGUE => ['nom' => DEMO_COLLEGUE_NOM, 'hash' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT)],
        ]);
        cle_secrete();
        foreach (demo_donnees(aujourdhui()) as $fichier => $contenu) {
            is_string($contenu) ? ecrire_fichier(tva_chemin($fichier), $contenu) : ecrire_json(tva_chemin($fichier), $contenu, false);
        }
        ecrire_json(chemin_data('demo.json'), ['le' => aujourdhui()]);
        return true;
    });
}

/** Les fichiers de data-demo/tva : deux imports ComptaZap (Alice, Karim), le suivi partagé et son journal. */
function demo_donnees(string $auj): array
{
    $mois = substr($auj, 0, 7);                  // mois affiché à l'ouverture
    $precedent = tva_mois_plus($mois, -1);       // période des CA3 mensuelles de ce mois
    $j = (int)substr($auj, 8, 2);
    $an = (int)substr($auj, 0, 4);
    $heure = date('H:i', max(strtotime("$auj 08:05"), time() - 3600));  // dépôts d'aujourd'hui : avant maintenant
    $fr = fn(string $iso) => date('d/m/Y', strtotime("$iso 12:00"));
    $jour = fn(int $decalage) => max(1, min(28, $j + $decalage));  // jour limite habituel, placé autour d'aujourd'hui
    $A = DEMO_IDENTIFIANT;
    $K = DEMO_COLLEGUE;

    // [n, nom, régime ComptaZap, type, décalage du jour limite, état du mois, qui, activité]
    // Types : M mensuelle, T trimestrielle, S réel simplifié (exercice civil), S2 réel simplifié (clôture décalée),
    // F franchise ou non assujetti, N nouveau dossier (pas encore de dépôt). États : depose, retard_depose (déposée après la
    // date limite), a_faire.
    $dossiers = [
        [1, 'BOULANGERIE DU PONT FICTIF', 'Réel normal', 'M', -6, 'depose', $A, 'Boulangerie-pâtisserie'],
        [2, 'ATELIER MÉTAL EXEMPLE', 'Réel normal', 'M', -5, 'a_faire', $A, 'Chaudronnerie'],
        [3, 'GARAGE DES TILLEULS DÉMO', 'Mini-réel', 'M', -2, 'a_faire', $K, 'Entretien automobile'],
        [4, 'STUDIO LUMEN EXEMPLE', 'Réel normal', 'M', -1, 'depose', $A, 'Studio graphique'],
        [5, 'TRANSPORTS VENT D\'OUEST FICTIF', 'Réel normal', 'M', -3, 'retard_depose', $K, 'Transport routier de fret'],
        [6, 'LA TABLE IMAGINAIRE', 'Réel normal', 'M', 1, 'a_faire', $A, 'Restauration traditionnelle'],
        [7, 'NOVA LOGICIELS EXEMPLE', 'Mini-réel', 'M', 2, 'a_faire', $K, 'Édition de logiciels'],
        [8, 'ÉPICERIE LES COMPTOIRS FICTIFS', 'Réel normal', 'M', 4, 'depose', $A, 'Épicerie fine'],
        [9, 'BATI-RÉNOV DÉMO', 'Réel normal', 'M', 6, 'a_faire', $K, 'Travaux de rénovation'],
        [10, 'PHARMACIE DU CARREFOUR FICTIF', 'Réel normal', 'M', 8, 'a_faire', $A, 'Pharmacie'],
        [11, 'HOLDING ALTAÏR EXEMPLE', 'Réel normal', 'N', 0, 'a_faire', $A, 'Holding animatrice'],
        [12, 'CAFÉ DES ARCADES FICTIF', 'Réel normal', 'M', 3, 'a_faire', $K, 'Débit de boissons'],
        [13, 'TRAIT D\'ARCHITECTE FICTIF', 'Réel normal', 'T', 5, 'a_faire', $K, 'Architecture'],
        [14, 'CONSEIL HORIZON EXEMPLE', 'Réel normal', 'T', -4, 'depose', $A, 'Conseil en gestion'],
        [15, 'SCI DES MARRONNIERS DÉMO', 'Réel normal', 'T', 10, 'a_faire', $K, 'Location de locaux professionnels'],
        [16, 'FLEURS ET JARDINS DÉMO', 'Réel simplifié', 'S', 0, 'a_faire', $A, 'Fleuriste'],
        [17, 'MENUISERIE COPEAU FICTIF', 'Réel simplifié', 'S2', 7, 'a_faire', $K, 'Menuiserie'],
        [18, 'AUTO-ÉCOLE LA PRIORITÉ EXEMPLE', 'Réel simplifié', 'M', 9, 'a_faire', $A, 'Enseignement de la conduite'],
        [19, 'EI LÉA FONTAINE', 'Franchise en base', 'F', 0, '', $A, 'Cours de piano'],
        [20, 'ASSOCIATION LES AMIS DU QUARTIER', 'Non assujetti', 'F', 0, '', $K, 'Association de quartier'],
    ];

    $obligations = $declarations = [];
    $ajouter = function (string $siren, string $nom, string $regime, string $form, string $debut, string $fin, string $limite, ?string $depot,
        float $montant, bool $credit = false, string $type = 'Déclaration initiale', string $h = '10:12') use (&$declarations, $fr) {
        $declarations[] = ['siren' => $siren, 'rof' => 'TVA1', 'client_name' => $nom, 'periode_debut' => $fr($debut), 'periode_fin' => $fr($fin),
            'regime' => $regime, 'type_depot' => $type, 'mode_transmission' => 'EDI', 'date_depot' => $depot ? $fr($depot) . " $h:00" : '',
            'date_limite_depot' => $fr($limite), 'montant' => $montant, 'is_credit' => $credit, 'numero_formulaire' => $form];
    };
    // Dépôt du mois : quelques jours avant la limite, jamais après aujourd'hui ni avant le début du mois
    $depot_du_mois = fn(string $limite) => max("$mois-01", min($auj, plus_jours($limite, -2)));

    foreach ($dossiers as [$n, $nom, $regime, $type, $decalage, $etat, $qui, $activite]) {
        mt_srand(1000 + $n);
        $siren = demo_siren($n);
        $creation = $type === 'N' ? tva_mois_plus($mois, -2) . '-01' : sprintf('%04d-%02d-01', $an - 3 - $n % 9, 1 + $n % 12);
        $obligations[$n] = ['siren' => $siren, 'nom' => $nom, 'rof' => 'TVA1', 'regime' => $regime, 'date_creation' => $fr($creation), 'activite' => $activite];
        $d = $jour($decalage);
        $montant = fn() => (float)(mt_rand(40, 900) * 10);
        if ($type === 'M') {  // CA3 mensuelles : quinze mois d'historique, puis le mois en cours selon l'état
            $debut = $n === 18 ? -5 : -15;  // auto-école : au réel normal depuis cinq mois seulement (régime corrigé à la main)
            for ($k = $debut; $k <= -1; $k++) {
                $p = tva_mois_plus($mois, $k);
                $limite = tva_jour_du_mois(tva_mois_plus($p, 1), $d);
                $courant = $k === -1;
                if ($courant && $etat === 'a_faire') {
                    continue;
                }
                $depot = $courant ? ($etat === 'retard_depose' ? $auj : $depot_du_mois($limite)) : plus_jours($limite, -mt_rand(1, 6));
                $credit = $n === 4 && $courant;
                $ajouter($siren, $nom, $regime, '3310CA3', "$p-01", tva_dernier_jour($p), $limite, $depot, $montant(), $credit, 'Déclaration initiale',
                    $courant && $depot === $auj ? $heure : sprintf('%02d:%02d', mt_rand(8, 18), mt_rand(0, 59)));
            }
            if ($n === 6) {  // une rectificative, visible dans la fiche du dossier
                $p = tva_mois_plus($mois, -3);
                $ajouter($siren, $nom, $regime, '3310CA3', "$p-01", tva_dernier_jour($p), tva_jour_du_mois(tva_mois_plus($p, 1), $d),
                    plus_jours(tva_jour_du_mois(tva_mois_plus($p, 1), $d), 9), $montant(), false, 'Déclaration rectificative');
            }
        } elseif ($type === 'T') {  // CA3 trimestrielles : trimestres civils des quinze derniers mois
            for ($k = -16; $k <= -1; $k++) {
                $fin = tva_mois_plus($mois, $k);
                if (!in_array((int)substr($fin, 5, 2), [3, 6, 9, 12], true)) {
                    continue;
                }
                $limite = tva_jour_du_mois(tva_mois_plus($fin, 1), $d);
                if ($k === -1 && $etat === 'a_faire') {
                    continue;
                }
                $depot = $k === -1 ? $depot_du_mois($limite) : plus_jours($limite, -mt_rand(1, 6));
                $ajouter($siren, $nom, $regime, '3310CA3', tva_mois_plus($fin, -2) . '-01', tva_dernier_jour($fin), $limite, $depot, $montant() * 3);
            }
        } elseif ($type === 'S' || $type === 'S2') {
            // Acomptes 3514 de juillet et de décembre, déjà échus
            foreach ([$an - 2, $an - 1, $an] as $a) {
                foreach (['07', '12'] as $m) {
                    if ("$a-$m" >= $mois) {
                        continue;
                    }
                    $limite = tva_jour_du_mois("$a-$m", 15);
                    $ajouter($siren, $nom, $regime, '3514', "$a-01-01", "$a-12-31", $limite, plus_jours($limite, -mt_rand(1, 5)), $montant());
                }
            }
            // CA12 annuelle : en mai (exercice civil) ; trois mois après la clôture sinon (ici : à déposer ce mois-ci)
            $mois_ca12 = $type === 'S' ? '05' : substr($mois, 5, 2);
            $jour_ca12 = $type === 'S' ? 5 : $d;
            foreach ([$an - 2, $an - 1, $an] as $a) {
                $echeance = "$a-$mois_ca12";
                if ($echeance >= $mois) {
                    continue;
                }
                $cloture = tva_mois_plus($echeance, -3);
                $limite = tva_jour_du_mois($echeance, $jour_ca12);
                $ajouter($siren, $nom, $regime, '3517SCA12', tva_mois_plus($cloture, -11) . '-01', tva_dernier_jour($cloture), $limite,
                    plus_jours($limite, -mt_rand(2, 10)), $montant() * 4);
            }
        }
    }

    // Reste à payer sur le compte fiscal (fiche du dossier)
    $p2 = tva_mois_plus($mois, -2);
    $paiements = [['siren' => demo_siren(2), 'dette_reference' => 'TVA ' . substr($p2, 5, 2) . '/' . substr($p2, 0, 4),
        'dette_date_limite' => $fr(tva_jour_du_mois($precedent, $jour(-5))), 'dette_montant_du' => 1840.0, 'paiement_date' => '',
        'paiement_montant' => null, 'solde' => 1840.0]];

    // Deux imports : le portefeuille ComptaZap d'Alice (ce matin) et celui de Karim (hier soir), fusionnés à l'affichage
    $de = fn(array $ns) => array_values(array_intersect_key($obligations, array_flip($ns)));
    $sirens = fn(array $ns) => array_map('demo_siren', $ns);
    $source = function (string $par, string $recu, array $ns) use ($de, $sirens, $declarations, $paiements) {
        $s = $sirens($ns);
        return ['recu_le' => $recu, 'par' => $par, 'poste' => '', 'maj_comptazap' => substr($recu, 0, 10), 'obligations' => $de($ns),
            'declarations' => array_values(array_filter($declarations, fn($x) => in_array($x['siren'], $s, true))),
            'paiements' => array_values(array_filter($paiements, fn($x) => in_array($x['siren'], $s, true))), 'forces' => (object)[], 'ignores' => []];
    };
    $alice = [1, 2, 4, 6, 8, 10, 11, 14, 16, 18, 19];
    $karim = [3, 5, 7, 9, 12, 13, 15, 17, 20];

    // Suivi partagé du mois : statuts, priorités, notes de chacun ; réglages des dossiers
    $quand = fn(int $jours, string $h) => date('Y-m-d', strtotime("$auj 12:00 -$jours days")) . "T$h";
    $note = fn(string $texte, string $par, int $jours, string $h) => ['texte' => $texte, 'par' => $par, 'le' => $quand($jours, $h)];
    $s = demo_siren(...);
    $suivi = ['dossiers' => [], 'mois' => [$mois => []]];
    foreach ($dossiers as [$n, , , , , , $qui]) {
        $suivi['dossiers'][$s($n)] = ['qui' => $qui];
    }
    $suivi['dossiers'][$s(2)]['remarque'] = $note('Le client envoie ses pièces au dernier moment : relancer dès le 5 du mois.', DEMO_NOM, 40, '09:12');
    $suivi['dossiers'][$s(10)]['remarque'] = $note('Deux taux de TVA (2,1 % et 20 %) : contrôler la ventilation des ventes avant de déposer.', DEMO_COLLEGUE_NOM, 75, '16:40');
    $suivi['dossiers'][$s(11)]['remarque'] = $note('Nouveau client : premier dépôt de CA3 à faire, mandat EDI signé.', DEMO_NOM, 20, '11:05');
    $suivi['dossiers'][$s(12)] += ['plus_suivi' => true, 'remarque' => $note('Repris par un autre cabinet : plus rien à déclarer chez nous.', DEMO_COLLEGUE_NOM, 30, '17:55')];
    $suivi['dossiers'][$s(18)] += ['regime' => 'CA3', 'remarque' => $note('Passé au réel normal (CA3 mensuelle) : ComptaZap indique encore le simplifié.', DEMO_NOM, 150, '10:30')];
    $suivi['dossiers'][$s(17)]['remarque'] = $note('Exercice clos au ' . date('d/m', strtotime(tva_dernier_jour(tva_mois_plus($mois, -3)) . ' 12:00'))
        . ' : la CA12 se dépose trois mois après.', DEMO_COLLEGUE_NOM, 60, '14:20');
    $m = &$suivi['mois'][$mois];
    $m[$s(2)] = ['statut' => 'attente_pieces', 'priorite' => 'urgent', 'notes' => [
        $A => $note('Il manque les factures d\'achat du mois : client relancé par téléphone.', DEMO_NOM, 1, '09:40'),
        $K => $note('Il les dépose ce soir dans le partage, je regarde demain matin.', DEMO_COLLEGUE_NOM, 0, '08:55')]];
    $m[$s(3)] = ['statut' => 'a_reviser', 'priorite' => 'urgent', 'notes' => [
        $K => $note('Écart de 312 € sur la TVA collectée, en cours de rapprochement.', DEMO_COLLEGUE_NOM, 0, '09:20')]];
    $m[$s(6)] = ['statut' => 'pret', 'notes' => [$A => $note('Tout est saisi, à déposer.', DEMO_NOM, 0, '08:30')]];
    $m[$s(7)] = ['statut' => 'a_reviser', 'priorite' => 'urgent', 'qui' => $A, 'notes' => [
        $K => $note('Crédit de TVA du mois dernier à reporter : vérifier la ligne 22.', DEMO_COLLEGUE_NOM, 2, '18:05'),
        $A => $note('Je reprends ce dossier cette semaine.', DEMO_NOM, 1, '10:10')]];
    $m[$s(9)] = ['statut' => 'a_faire', 'priorite' => 'attendre'];
    $m[$s(10)] = ['statut' => 'a_reviser'];
    $m[$s(13)] = ['statut' => 'attente_pieces', 'notes' => [$K => $note('Relevés bancaires du trimestre demandés.', DEMO_COLLEGUE_NOM, 3, '11:45')]];
    $m[$s(15)] = ['priorite' => 'attendre'];
    $m[$s(17)] = ['statut' => 'a_reviser', 'notes' => [$K => $note('Acomptes de l\'exercice à reprendre dans la CA12.', DEMO_COLLEGUE_NOM, 4, '15:00')]];
    unset($m);

    // Journal : qui a changé quoi (les plus anciens d'abord, comme ils ont été écrits)
    $journal = [];
    $ligne = function (int $jours, string $h, string $par, int $n, ?string $mois_l, string $champ, $avant, $apres) use (&$journal, $auj, $s) {
        $journal[] = ['t' => date('Y-m-d', strtotime("$auj 12:00 -$jours days")) . "T$h:00+01:00", 'par' => $par, 'siren' => $s($n),
            'mois' => $mois_l, 'champ' => $champ, 'avant' => $avant, 'apres' => $apres];
    };
    $ligne(150, '10:30', DEMO_NOM, 18, null, 'regime', '', 'CA3');
    $ligne(30, '17:55', DEMO_COLLEGUE_NOM, 12, null, 'plus_suivi', false, true);
    $ligne(4, '15:00', DEMO_COLLEGUE_NOM, 17, $mois, 'statut', 'a_faire', 'a_reviser');
    $ligne(3, '11:45', DEMO_COLLEGUE_NOM, 13, $mois, 'statut', 'a_faire', 'attente_pieces');
    $ligne(2, '18:05', DEMO_COLLEGUE_NOM, 7, $mois, 'note', '', 'Crédit de TVA du mois dernier à reporter : vérifier la ligne 22.');
    $ligne(2, '18:06', DEMO_COLLEGUE_NOM, 7, $mois, 'priorite', 'normal', 'urgent');
    $ligne(1, '09:38', DEMO_NOM, 2, $mois, 'statut', 'a_faire', 'attente_pieces');
    $ligne(1, '09:40', DEMO_NOM, 2, $mois, 'note', '', 'Il manque les factures d\'achat du mois : client relancé par téléphone.');
    $ligne(1, '10:09', DEMO_NOM, 7, $mois, 'qui', $K, $A);
    $ligne(1, '10:10', DEMO_NOM, 7, $mois, 'statut', 'a_faire', 'a_reviser');
    $ligne(0, '08:30', DEMO_NOM, 6, $mois, 'statut', 'a_reviser', 'pret');
    $ligne(0, '08:55', DEMO_COLLEGUE_NOM, 2, $mois, 'priorite', 'normal', 'urgent');
    $ligne(0, '09:20', DEMO_COLLEGUE_NOM, 3, $mois, 'statut', 'a_faire', 'a_reviser');

    // Dossiers saisis à la main (sans ComptaZap) et coordonnées des clients ; un dépôt coché à la main par Karim
    $manuel = ['dossiers' => [
        demo_siren(21) => ['nom' => 'MARC LEROY PHOTOGRAPHIE', 'regime' => 'CA3', 'jour' => $jour(5), 'activite' => 'Photographe',
            'cree_le' => plus_jours($auj, -12), 'maj' => ['par' => DEMO_NOM, 'le' => $quand(12, '10:00')]],
        demo_siren(22) => ['nom' => 'LES ATELIERS DU CANAL', 'regime' => 'CA3', 'jour' => $jour(-1), 'activite' => 'Location d\'ateliers d\'artistes',
            'cree_le' => plus_jours($auj, -12), 'maj' => ['par' => DEMO_COLLEGUE_NOM, 'le' => $quand(12, '10:05')]],
    ], 'declarations' => [], 'coordonnees' => []];
    $courriel = fn(string $nom) => 'contact@' . trim(preg_replace('/[^a-z]+/', '-', strtolower(sans_accents($nom))), '-') . '.test';
    foreach ([1 => 'Paul Dupont', 2 => 'Nadia Ferrand', 4 => 'Hugo Lemoine', 6 => 'Inès Morel', 7 => 'Sarah Nguyen', 10 => 'Claire Petit',
        21 => 'Marc Leroy', 22 => 'Yann Kerbrat'] as $n => $contact) {
        $nom = $n > 20 ? $manuel['dossiers'][demo_siren($n)]['nom'] : $dossiers[$n - 1][1];
        $manuel['coordonnees'][demo_siren($n)] = ['contact' => $contact, 'email' => $courriel($nom), 'telephone' => '01 00 00 00 ' . sprintf('%02d', $n)];
    }
    $suivi['dossiers'][demo_siren(21)] = ['qui' => $A];
    $suivi['dossiers'][demo_siren(22)] = ['qui' => $K];
    $suivi['mois'][$mois][demo_siren(22)] = ['deposes' => ['CA3' => ['le' => min($auj, plus_jours("$mois-01", max(0, $j - 2))), 'par' => DEMO_COLLEGUE_NOM,
        't' => $quand(0, '08:20')]]];
    $ligne(0, '08:20', DEMO_COLLEGUE_NOM, 22, $mois, 'depose', '', 'CA3 ' . $suivi['mois'][$mois][demo_siren(22)]['deposes']['CA3']['le']);

    return [
        'manuel.json' => $manuel,
        "comptazap-$A.json" => $source(DEMO_NOM, date('Y-m-d\TH:i', max(strtotime("$auj 08:10"), time() - 1500)), $alice),
        "comptazap-$K.json" => $source(DEMO_COLLEGUE_NOM, date('Y-m-d', strtotime("$auj 12:00 -1 day")) . 'T18:10', $karim),
        'suivi.json' => $suivi,
        'journal.jsonl' => implode('', array_map(fn($l) => json_encode($l, JSON_UNESCAPED_UNICODE) . "\n", $journal)),
    ];
}
