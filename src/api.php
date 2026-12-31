<?php
/**
 * L'API JSON du Suivi TVA (interface : public/app.js et public/tva.js). Toute l'API exige une session, sauf la connexion.
 * Les POST doivent porter l'en-tête X-Suivi (posé par l'interface) : aucun autre site ne peut les envoyer.
 *
 * Sources du portefeuille, toutes facultatives : import ComptaZap (lu par le navigateur), fichier CSV ou saisie à la main.
 * Services extérieurs, tous facultatifs : connexion Microsoft, PDF des déclarations dans SharePoint, liens Pennylane.
 */
declare(strict_types=1);

final class Api
{
    private array $moi = [];

    public function traiter(string $methode, string $chemin): void
    {
        if ($chemin === '/api/connexion/options' && $methode === 'GET') {
            json_reponse(200, ['microsoft' => connexion_microsoft_disponible(), 'mot_de_passe' => mode_connexion() === '', 'demo' => MODE_DEMO,
                'cabinet' => CABINET_NOM]);
        }
        if (in_array($chemin, ['/api/connexion', '/api/deconnexion'], true) && ($_SERVER['HTTP_X_SUIVI'] ?? '') !== '1') {
            arret(403, 'Requête refusée.');  // seulement depuis l'interface (aucun autre site ne peut connecter ou déconnecter)
        }
        if ($chemin === '/api/connexion' && $methode === 'POST') {
            json_reponse(...$this->connexion());
        }
        if ($chemin === '/api/microsoft/connexion' && $methode === 'GET') {
            connexion_microsoft_disponible() ? redirection(microsoft_flux_demarrer('connexion')) : page_redirection('/?microsoft=indisponible');
        }
        if ($chemin === '/api/deconnexion' && $methode === 'POST') {
            session_demarrer();
            if (!empty($_SESSION['identifiant'])) {
                journal_securite('deconnexion', $_SESSION['identifiant']);
            }
            $_SESSION = [];
            session_destroy();
            json_reponse(200, ['ok' => true]);
        }
        $this->moi = exiger_connexion(($_SERVER['HTTP_X_SUIVI_AUTO'] ?? '') !== '1');  // relectures automatiques : pas une activité
        $routes = [
            ['GET', '/api/moi', 'moi'], ['POST', '/api/mot-de-passe', 'mot_de_passe'],
            ['GET', '/api/microsoft/lier', 'microsoft_lier'], ['GET', '/api/securite', 'securite'],
            ['POST', '/api/securite/mode', 'securite_mode'], ['POST', '/api/securite/delier', 'securite_delier'],
            ['POST', '/api/securite/fermer-sessions', 'securite_fermer_sessions'], ['GET', '/api/sources', 'sources'],
            // Suivi TVA
            ['GET', '/api/tva', 'tva'], ['GET', '/api/tva/dossier', 'tva_fiche'], ['POST', '/api/tva/suivi', 'tva_suivi_modifier'],
            ['POST', '/api/tva/import', 'tva_import'], ['GET', '/api/tva/pdf', 'tva_pdf_adresse'],
            // Portefeuille sans ComptaZap : dossiers saisis, fichiers CSV ; coordonnées de tous les dossiers
            ['POST', '/api/tva/dossier', 'tva_dossier_enregistrer'], ['POST', '/api/tva/dossier/retirer', 'tva_dossier_retirer'],
            ['POST', '/api/tva/coordonnees', 'tva_coordonnees'], ['POST', '/api/tva/fichier', 'tva_fichier'],
        ];
        $connue = false;
        foreach ($routes as [$verbe, $motif, $nom]) {
            if ($motif === $chemin) {
                $connue = true;
                if ($verbe === $methode) {
                    $r = $this->$nom();
                    json_reponse(...(is_array($r) && isset($r[0], $r[1]) && is_int($r[0]) && count($r) === 2 ? $r : [200, $r]));
                }
            }
        }
        arret($connue ? 405 : 404, $connue ? 'Méthode non permise.' : 'Introuvable.');
    }

    // ---------- Connexion et compte ----------
    private function connexion(): array
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '?';
        $d = corps();
        $id = strtolower(trim((string)($d['identifiant'] ?? '')));
        if (mode_connexion() !== '') {
            return [403, ['erreur' => MESSAGES_MICROSOFT['mot_de_passe'], 'microsoft' => true]];
        }
        if (essais_trop_nombreux($ip, $id)) {
            journal_securite('connexion_bloquee', isset(comptes_lire()[$id]) ? $id : null);
            return [429, ['erreur' => 'Trop d\'essais : réessayez dans 15 minutes.']];
        }
        $compte = comptes_verifier($id, $d['mot_de_passe'] ?? null);
        if (!$compte) {
            noter_essai_rate($ip, $id);
            journal_securite('connexion_refusee', isset(comptes_lire()[$id]) ? $id : null, ['methode' => 'mot_de_passe']);
            return [401, ['erreur' => 'Identifiant ou mot de passe incorrect.']];
        }
        ouvrir_session($compte, 'mot_de_passe');
        journal_securite('connexion', $compte['identifiant'], ['methode' => 'mot_de_passe', 'mfa' => false]);
        return [200, $compte + ['methode' => 'mot_de_passe', 'mfa' => false, 'demo' => MODE_DEMO]];
    }

    /** Retour de la page Microsoft (connexion, ou liaison du compte) : jamais d'erreur brute, toujours un retour au site. */
    public function retour_microsoft(): never
    {
        try {
            [$flux, $r, $infos, $mfa] = microsoft_flux_terminer($_GET);
            $ms = ['oid' => (string)($infos['oid'] ?? ''), 'tid' => (string)$infos['tid'],
                'adresse' => strtolower((string)($infos['preferred_username'] ?? $infos['email'] ?? ''))];
            if ($flux['but'] === 'lier') {
                if ($refus = comptes_lier_microsoft((string)$flux['identifiant'], $ms)) {
                    journal_securite('liaison_refusee', $flux['identifiant'], ['adresse' => $ms['adresse'], 'motif' => $refus]);
                    page_redirection("/?microsoft=$refus");
                }
                (new CompteMicrosoft((string)$flux['identifiant']))->adopter($r, $infos);  // accès aux PDF du cabinet du même coup
                journal_securite('microsoft_lie', $flux['identifiant'], ['adresse' => $ms['adresse'], 'mfa' => $mfa]);
                page_redirection('/?microsoft=lie');
            }
            $compte = compte_par_microsoft($ms['oid'], $ms['tid']);
            if (!$compte && ($compte = compte_a_lier($infos))) {  // première connexion : lié tout seul (réglage « domaine »)
                if ($refus = comptes_lier_microsoft($compte['identifiant'], $ms)) {
                    page_redirection("/?microsoft=$refus");
                }
                journal_securite('microsoft_lie', $compte['identifiant'], ['adresse' => $ms['adresse'], 'motif' => 'première connexion']);
            }
            if (!$compte) {
                journal_securite('connexion_refusee', null, ['methode' => 'microsoft', 'adresse' => $ms['adresse'], 'motif' => 'compte non lié']);
                page_redirection('/?microsoft=inconnu');
            }
            if (mode_connexion() === 'microsoft_mfa' && $mfa !== true) {
                journal_securite('connexion_refusee', $compte['identifiant'], ['methode' => 'microsoft', 'motif' => 'sans double authentification']);
                page_redirection('/?microsoft=mfa');
            }
            (new CompteMicrosoft($compte['identifiant']))->adopter($r, $infos);
            ouvrir_session($compte, 'microsoft', $mfa);
            journal_securite('connexion', $compte['identifiant'], ['methode' => 'microsoft', 'mfa' => $mfa, 'adresse' => $ms['adresse']]);
            page_redirection('/');
        } catch (ErreurMicrosoft $e) {
            $cle = array_key_exists($e->getMessage(), MESSAGES_MICROSOFT) ? $e->getMessage() : 'erreur';
            journal_securite('connexion_refusee', null, ['methode' => 'microsoft', 'motif' => $cle]);
            page_redirection("/?microsoft=$cle");
        } catch (Throwable $e) {
            error_log('Suivi TVA : ' . $e);
            page_redirection('/?microsoft=erreur');
        }
    }

    private function moi(): array
    {
        return $this->moi + ['demo' => MODE_DEMO];
    }

    /** Nouvelle génération de sessions (mot de passe changé, sessions fermées) : celle-ci reste ouverte. */
    private function garder_cette_session(int $generation): void
    {
        session_demarrer();
        $_SESSION['generation'] = $generation;
        session_write_close();
    }

    private function mot_de_passe(): array
    {
        if (MODE_DEMO) {
            arret(409, 'Mode démo : le changement de mot de passe est désactivé ici (le compte reste demo / demo).', ['demo' => true]);
        }
        $d = corps();
        if (!comptes_verifier($this->moi['identifiant'], $d['ancien'] ?? null)) {
            throw new ErreurSaisie(['ancien' => 'Mot de passe actuel incorrect.']);
        }
        try {
            sous_verrou(fn() => comptes_changer($this->moi['identifiant'], $d['nouveau'] ?? null));
        } catch (InvalidArgumentException $e) {
            throw new ErreurSaisie(['nouveau' => $e->getMessage()]);
        }
        $this->garder_cette_session(comptes_lire()[$this->moi['identifiant']]['generation']);
        journal_securite('mot_de_passe_change', $this->moi['identifiant']);
        return ['ok' => true];
    }

    // ---------- Sécurité : compte Microsoft (Entra ID, Authenticator), mode de connexion, journal ----------
    private function microsoft_lier(): never
    {
        connexion_microsoft_disponible() ? redirection(microsoft_flux_demarrer('lier', $this->moi['identifiant']))
            : page_redirection('/?microsoft=indisponible');
    }

    private function securite(): array
    {
        $comptes = comptes_lire();
        $ms = $comptes[$this->moi['identifiant']]['microsoft'] ?? null;
        return [
            'session' => ['methode' => $this->moi['methode'], 'mfa' => $this->moi['mfa']],
            'microsoft' => $ms ? ['adresse' => $ms['adresse'], 'lie_le' => $ms['lie_le']] : null,
            'comptes' => array_map(fn($id, $c) => ['identifiant' => $id, 'nom' => $c['nom'], 'lie' => !empty($c['microsoft'])], array_keys($comptes), $comptes),
            'mode' => mode_connexion(), 'modes' => MODES_CONNEXION, 'disponible' => connexion_microsoft_disponible(),
            'mot_de_passe' => !empty($comptes[$this->moi['identifiant']]['hash']) && mode_connexion() === '',
            'journal' => journal_du_compte($this->moi['identifiant']),
            'duree' => ['inactivite' => SESSION_INACTIVITE, 'max' => SESSION_DUREE_MAX], 'demo' => MODE_DEMO,
        ];
    }

    /** Mode de connexion du cabinet. Jamais de blocage : Microsoft seulement si l'on est soi-même lié ; double
     *  authentification exigée seulement si on vient soi-même de se connecter ainsi. */
    private function securite_mode(): array
    {
        $mode = (string)(corps()['mode'] ?? '');
        if (!array_key_exists($mode, MODES_CONNEXION)) {
            throw new ErreurSaisie(['mode' => 'Mode inconnu.']);
        }
        if ($mode !== '') {
            if (!connexion_microsoft_disponible()) {
                throw new ErreurSaisie(['mode' => MESSAGES_MICROSOFT['indisponible']]);
            }
            if (empty(comptes_lire()[$this->moi['identifiant']]['microsoft'])) {
                throw new ErreurSaisie(['mode' => 'Liez d\'abord votre compte Microsoft (bouton ci-dessus) : sinon vous ne pourriez plus vous connecter.']);
            }
        }
        if ($mode === 'microsoft_mfa' && $this->moi['mfa'] !== true) {
            throw new ErreurSaisie(['mode' => 'Connectez-vous d\'abord avec Microsoft et Microsoft Authenticator : cela vérifie que la double authentification marche.']);
        }
        sous_verrou(function () use ($mode) {
            $p = lire_json(chemin_data('parametres.json'), []);
            $p['ModeConnexion'] = $mode;
            ecrire_json(chemin_data('parametres.json'), $p);
        });
        journal_securite('mode_connexion', $this->moi['identifiant'], ['mode' => $mode]);
        return $this->securite();
    }

    private function securite_delier(): array
    {
        if (mode_connexion() !== '') {
            throw new ErreurSaisie(['microsoft' => 'Repassez d\'abord en « Microsoft ou mot de passe » : sinon vous ne pourriez plus vous connecter.']);
        }
        comptes_delier_microsoft($this->moi['identifiant']);
        journal_securite('microsoft_delie', $this->moi['identifiant']);
        return $this->securite();
    }

    private function securite_fermer_sessions(): array
    {
        $this->garder_cette_session(comptes_fermer_sessions($this->moi['identifiant']));
        journal_securite('sessions_fermees', $this->moi['identifiant']);
        return ['ok' => true];
    }

    /** Paramètres › Sources : ce qui alimente le suivi et les services reliés, « connecté » ou « non configuré ». */
    private function sources(): array
    {
        $ms = new CompteMicrosoft($this->moi['identifiant']);
        return pf_sources() + ['demo' => MODE_DEMO,
            'microsoft' => ['configure' => microsoft_client_id() !== '', 'disponible' => connexion_microsoft_disponible(),
                'lie' => !empty(comptes_lire()[$this->moi['identifiant']]['microsoft'])],
            'sharepoint' => ['configure' => reglage('pdf_sharepoint') !== '', 'adresse' => reglage('pdf_sharepoint'), 'compte' => $ms->adresse()],
            'pennylane' => pennylane_etat()];
    }

    // ---------- Suivi TVA ----------
    private function tva(): array
    {
        $mois = (string)($_GET['mois'] ?? '');
        $mois = tva_valide_mois($mois) ? $mois : date('Y-m');
        [$lignes, $cz, $sans] = tva_lignes($mois);
        $suivies = array_values(array_filter($lignes, fn($l) => !$l['plus_suivi']));
        $par_personne = [];
        $noms = comptes_noms();
        foreach ($noms as $id => $nom) {
            $siennes = array_filter($suivies, fn($l) => $l['qui'] === $id);
            if ($siennes) {
                $par_personne[] = ['id' => $id, 'nom' => $nom, 'total' => count($siennes), 'declarees' => count(array_filter($siennes, fn($l) => $l['fait']))];
            }
        }
        return ['mois' => $mois, 'libelle' => majuscule_initiale(tva_libelle_mois($mois)), 'precedent' => tva_mois_plus($mois, -1), 'suivant' => tva_mois_plus($mois, 1),
            'lignes' => $lignes, 'sans' => $sans, 'personnes' => (object)$noms, 'statuts' => TVA_STATUTS, 'priorites' => TVA_PRIORITES,
            'regimes' => TVA_REGIMES_FORCES, 'regimes_saisis' => PF_REGIMES, 'moi' => $this->moi['identifiant'], 'demo' => MODE_DEMO,
            'sources' => $cz['sources'], 'pennylane' => (object)pennylane_liens(), 'pdf' => MODE_DEMO || reglage('pdf_sharepoint') !== '',
            'chiffres' => ['total' => count($suivies), 'declarees' => count(array_filter($suivies, fn($l) => $l['fait'])),
                'retard' => count(array_filter($suivies, fn($l) => $l['alerte'] === 'retard')),
                'bientot' => count(array_filter($suivies, fn($l) => $l['alerte'] === 'bientot')),
                'urgentes' => count(array_filter($suivies, fn($l) => !$l['fait'] && !$l['depose'] && $l['priorite'] === 'urgent')),
                'deposees' => count(array_filter($suivies, fn($l) => $l['depose'])),
                'attente' => count(array_filter($suivies, fn($l) => !$l['fait'] && $l['statut'] === 'attente_pieces')),
                'plus_suivis' => count($lignes) - count($suivies), 'par_personne' => $par_personne]];
    }

    /** Import des bases de ComptaZap, lues par le navigateur sur le PC de la personne connectée. */
    private function tva_import(): array
    {
        return tva_importer($this->moi, corps());
    }

    /** PDF d'une déclaration dans la sauvegarde SharePoint de ComptaZap, lu avec le compte Microsoft de la personne. */
    private function tva_pdf_adresse(): array
    {
        if (MODE_DEMO) {
            return [409, ['erreur' => DEMO_RESEAU, 'demo' => true]];
        }
        try {
            return tva_pdf(new CompteMicrosoft($this->moi['identifiant']), (string)($_GET['siren'] ?? ''), (string)($_GET['formulaire'] ?? ''),
                (string)($_GET['debut'] ?? ''), (string)($_GET['fin'] ?? ''), (string)($_GET['depot'] ?? ''));
        } catch (ErreurMicrosoft $e) {
            return [409, ['erreur' => $e->getMessage(), 'action' => $e->action]];
        }
    }

    private function tva_dossier_enregistrer(): array
    {
        return pf_enregistrer($this->moi, corps());
    }

    private function tva_dossier_retirer(): array
    {
        return pf_supprimer($this->moi, (string)(corps()['siren'] ?? ''));
    }

    private function tva_coordonnees(): array
    {
        $d = corps();
        return pf_coordonnees($this->moi, (string)($d['siren'] ?? ''), $d);
    }

    /** Fichier de dossiers ou de déclarations (CSV, ou cellules copiées depuis Excel) : aperçu, puis import. */
    private function tva_fichier(): array
    {
        $d = corps();
        return pf_importer($this->moi, (string)($d['type'] ?? ''), (string)($d['texte'] ?? ''), !empty($d['appliquer']));
    }

    private function tva_fiche(): array
    {
        return tva_dossier((string)($_GET['siren'] ?? ''));
    }

    /** Un champ du suivi (statut, qui, priorité, note ; ou, sans mois, remarque générale, qui par défaut, régime, plus suivi). */
    private function tva_suivi_modifier(): array
    {
        $d = corps();
        $mois = isset($d['mois']) && $d['mois'] !== null && $d['mois'] !== '' ? (string)$d['mois'] : null;
        return tva_modifier((string)($d['siren'] ?? ''), $mois, (string)($d['champ'] ?? ''), $d['valeur'] ?? null,
            array_key_exists('avant', $d) && $d['avant'] !== null ? (string)$d['avant'] : null, $this->moi);
    }
}
