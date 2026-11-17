<?php
/**
 * Compte Microsoft du cabinet (Microsoft Entra ID) : connexion au site (OpenID Connect, code d'autorisation + PKCE + nonce)
 * et, si le réglage « pdf_sharepoint » est rempli, lecture des PDF de déclarations dans SharePoint (Microsoft Graph, droit
 * Files.Read.All, jamais d'écriture). Le jeton d'identité est vérifié ici (signature RS256 par une clé publique de Microsoft,
 * application, organisation, dates, nonce), sans bibliothèque. Jetons de chacun chiffrés (AES-256-GCM) dans
 * data/microsoft/<identifiant>.json, renouvelés automatiquement.
 *
 * Réglages : « microsoft_client_id » (application déclarée dans Microsoft Entra, adresse de retour = adresse du site) et,
 * si cette adresse est déclarée en plateforme « Web », « microsoft_secret ». Sans identifiant d'application : mots de passe.
 */
declare(strict_types=1);

define('AUTORITE', getenv('SUIVI_TVA_AUTORITE') ?: 'https://login.microsoftonline.com/common/oauth2/v2.0');  // remplaçable : tests
define('EMETTEUR', getenv('SUIVI_TVA_EMETTEUR') ?: 'https://login.microsoftonline.com');  // « iss » des jetons : EMETTEUR/<tenant>/v2.0
define('GRAPH', getenv('SUIVI_TVA_GRAPH') ?: 'https://graph.microsoft.com/v1.0');
const TENANT_PERSONNEL = '9188040d-6c67-4c5b-b112-36a304b66dad';  // comptes Microsoft personnels (outlook.com, hotmail…)

final class ErreurMicrosoft extends Exception
{
    public function __construct(string $message, public ?array $action = null) { parent::__construct($message); }
}

/** Droits demandés : la connexion, plus la lecture des fichiers quand les PDF des déclarations sont dans SharePoint. */
function portees(): string
{
    return 'offline_access openid profile User.Read' . (reglage('pdf_sharepoint') !== '' ? ' Files.Read.All' : '');
}

function microsoft_client_id(): string
{
    return trim(reglage('microsoft_client_id'));
}

/** Secret de l'application (adresse du site déclarée en plateforme « Web ») : le serveur prouve à Microsoft que c'est bien
 *  lui qui échange le code. Jamais dans le dépôt : config.json (ignoré par git) ou variable d'environnement. */
function microsoft_secret(): string
{
    return trim(reglage('microsoft_secret'));
}

/** Erreur Microsoft -> [message clair, action]. */
function expliquer_microsoft(string $t): array
{
    if (str_contains($t, 'AADSTS65001') || str_contains($t, 'AADSTS90094') || stripos($t, 'consent') !== false) {
        return ['Un administrateur Microsoft du cabinet doit d\'abord autoriser l\'application (une seule fois).', ['type' => 'consentement']];
    }
    if (str_contains($t, 'AADSTS700016')) {
        return ['L\'identifiant d\'application Microsoft est inconnu (réglage « microsoft_client_id »).', ['type' => 'client_id']];
    }
    if (str_contains($t, 'AADSTS7000218')) {
        return ['L\'adresse du site est déclarée en « Web » dans Microsoft Entra : renseignez le réglage « microsoft_secret ».', null];
    }
    if (str_contains($t, 'AADSTS7000215') || str_contains($t, 'AADSTS7000222')) {
        return ['Secret de l\'application Microsoft invalide ou expiré : créez-en un nouveau dans Microsoft Entra.', null];
    }
    if (str_contains($t, 'AADSTS50076') || str_contains($t, 'AADSTS50079')) {  // le cabinet exige la double authentification
        return ['Double authentification exigée par le cabinet : validez dans Microsoft Authenticator.', ['type' => 'mfa']];
    }
    if (str_contains($t, 'invalid_grant') || str_contains($t, 'AADSTS70008') || str_contains($t, 'AADSTS54005')) {
        return ['Connexion trop ancienne ou déjà utilisée : recommencez.', null];
    }
    return [mb_substr(strtok($t, "\n") ?: 'Erreur Microsoft.', 0, 300), null];
}

/** Appel à Microsoft (http(), noyau.php) ; une coupure réseau, ou le mode démo, devient une ErreurMicrosoft. */
function ms_http(string $methode, string $url, array $entetes = [], $corps = null, int $delai = 30): array
{
    try {
        return http($methode, $url, $entetes, $corps, $delai);
    } catch (ErreurReseau $e) {
        throw new ErreurMicrosoft($e->getMessage(), $e->action);
    }
}

/** base64url -> octets (jetons Microsoft). */
function b64url(string $t): string
{
    return (string)base64_decode(strtr($t, '-_', '+/') . str_repeat('=', (4 - strlen($t) % 4) % 4));
}

/** Clé publique RSA (module n, exposant e d'une clé Microsoft) au format PEM, lisible par openssl. */
function cle_rsa_pem(string $n, string $e): string
{
    $longueur = function (int $l): string {
        $o = ltrim(pack('N', $l), "\0");
        return $l < 128 ? chr($l) : chr(0x80 | strlen($o)) . $o;
    };
    $der = fn(int $balise, string $v) => chr($balise) . $longueur(strlen($v)) . $v;
    $entier = fn(string $o) => $der(0x02, (ord($o[0] ?? "\0") > 0x7f ? "\0" : '') . $o);
    $cle = $der(0x30, $der(0x30, hex2bin('06092a864886f70d0101010500')) . $der(0x03, "\0" . $der(0x30, $entier(b64url($n)) . $entier(b64url($e)))));
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($cle), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

/** Clés publiques de Microsoft (signature des jetons d'identité), gardées 24 h ; relues si une clé inconnue apparaît. */
function microsoft_cles(bool $relire = false): array
{
    $chemin = chemin_data('microsoft-cles.json');
    $cache = lire_json($chemin, []);
    if (!$relire && ($cache['lu'] ?? 0) > time() - 86400 && !empty($cache['keys'])) {
        return $cache['keys'];
    }
    [$code, $corps] = ms_http('GET', preg_replace('#/oauth2/v2\.0$#', '', AUTORITE) . '/discovery/v2.0/keys', [], null, 15);
    $cles = json_decode($corps, true)['keys'] ?? null;
    if ($code !== 200 || !is_array($cles)) {
        throw new ErreurMicrosoft('Microsoft injoignable (clés de signature) : réessayez dans un instant.');
    }
    ecrire_json($chemin, ['lu' => time(), 'keys' => $cles], false);
    return $cles;
}

/** Jeton d'identité Microsoft vérifié : signé (RS256) par une clé Microsoft, émis pour l'application par l'organisation du
 *  compte, encore valable, et pour CETTE connexion (nonce). Retourne ses informations ; sinon la connexion est refusée. */
function verifier_id_token(string $jwt, string $client_id, ?string $nonce): array
{
    $p = explode('.', $jwt);
    $entete = count($p) === 3 ? (json_decode(b64url($p[0]), true) ?: []) : [];
    $infos = count($p) === 3 ? (json_decode(b64url($p[1]), true) ?: []) : [];
    if (($entete['alg'] ?? '') !== 'RS256' || empty($entete['kid'])) {
        throw new ErreurMicrosoft('Réponse de Microsoft non signée : connexion refusée.');
    }
    $trouver = fn(array $cles) => array_values(array_filter($cles, fn($k) => ($k['kid'] ?? '') === $entete['kid'] && ($k['kty'] ?? '') === 'RSA'))[0] ?? null;
    $cle = $trouver(microsoft_cles()) ?? $trouver(microsoft_cles(true));
    if (!$cle || openssl_verify("$p[0].$p[1]", b64url($p[2]), cle_rsa_pem((string)$cle['n'], (string)$cle['e']), OPENSSL_ALGO_SHA256) !== 1) {
        throw new ErreurMicrosoft('Signature Microsoft invalide : connexion refusée.');
    }
    $tid = (string)($infos['tid'] ?? '');
    $t = time();
    if (($infos['aud'] ?? '') !== $client_id || $tid === '' || ($infos['iss'] ?? '') !== EMETTEUR . "/$tid/v2.0"
        || (int)($infos['exp'] ?? 0) < $t - 300 || (int)($infos['nbf'] ?? $infos['iat'] ?? 0) > $t + 300
        || ($nonce !== null && !hash_equals($nonce, (string)($infos['nonce'] ?? '')))) {
        throw new ErreurMicrosoft('Jeton Microsoft non valable pour ce site : connexion refusée.');
    }
    return $infos;
}

/** Double authentification faite chez Microsoft (Authenticator, clé FIDO, Windows Hello) ? null si Microsoft ne le dit pas.
 *  Lue dans le jeton d'identité, sinon dans le jeton d'accès (reçu directement de Microsoft, en HTTPS). */
function double_authentification(array $infos, string $acces): ?bool
{
    $amr = $infos['amr'] ?? null;
    if (!is_array($amr)) {
        $p = explode('.', $acces);
        $amr = count($p) === 3 ? (json_decode(b64url($p[1]), true)['amr'] ?? null) : null;
    }
    return is_array($amr) ? (bool)array_intersect(['mfa', 'ngcmfa', 'fido'], $amr) : null;
}

/** Code d'autorisation (ou jeton de renouvellement) -> jetons Microsoft. Retour sur une adresse HTTPS (plateforme « Web ») : avec le secret, s'il y en a un. */
function microsoft_jetons(array $champs, string $client_id, string $autorite = AUTORITE): array
{
    $confidentiel = str_starts_with((string)($champs['redirect_uri'] ?? ''), 'https://') || !empty($champs['confidentiel']);
    unset($champs['confidentiel']);
    $secret = $confidentiel ? microsoft_secret() : '';
    if ($secret !== '') {
        $champs['client_secret'] = $secret;
    }
    [$code, $corps] = ms_http('POST', $autorite . '/token', ['Content-Type: application/x-www-form-urlencoded'],
        http_build_query($champs + ['client_id' => $client_id, 'scope' => portees()]));
    $r = json_decode($corps, true) ?: [];
    if ($code >= 400 || empty($r['access_token'])) {
        error_log('Suivi TVA, réponse Microsoft : ' . mb_substr((string)($r['error_description'] ?? $corps), 0, 300));
        [$m, $a] = expliquer_microsoft(($r['error_description'] ?? '') . ' ' . ($r['error'] ?? $corps));
        if (($a['type'] ?? '') === 'mfa' && is_string($r['claims'] ?? null)) {
            $a['claims'] = $r['claims'];  // défi de Microsoft, à renvoyer à la page de connexion
        }
        throw new ErreurMicrosoft($m, $a);
    }
    return $r + ['confidentiel' => $secret !== ''];
}

/** Page d'autorisation Microsoft (code + PKCE + nonce). Retourne [url, vérificateur, nonce]. */
function microsoft_autorisation(string $client_id, string $retour, string $etat, ?string $invite = 'select_account', string $autorite = AUTORITE,
    ?string $defi = null): array
{
    $verificateur = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
    $nonce = bin2hex(random_bytes(16));
    $url = $autorite . '/authorize?' . http_build_query(array_filter(['client_id' => $client_id, 'response_type' => 'code',
        'redirect_uri' => $retour, 'response_mode' => 'query', 'scope' => portees(), 'state' => $etat, 'nonce' => $nonce,
        'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verificateur, true)), '+/', '-_'), '='),
        'code_challenge_method' => 'S256', 'prompt' => $invite, 'claims' => $defi], fn($v) => $v !== null));
    return [$url, $verificateur, $nonce];
}

/** Jetons Microsoft d'une personne (pour lire les PDF dans SharePoint), gardés chiffrés et renouvelés tout seuls. Ils sont
 *  pris à la connexion avec Microsoft (ou à la liaison du compte, Paramètres › Sécurité). */
final class CompteMicrosoft
{
    private ?array $jetons = null;

    public function __construct(public string $identifiant)
    {
        $paquet = lire_json($this->chemin(), null);
        if (is_array($paquet) && isset($paquet['chiffre'])) {
            $clair = dechiffrer($paquet['chiffre'], 'microsoft');
            $this->jetons = $clair ? json_decode($clair, true) : null;
        }
    }

    private function chemin(): string
    {
        return chemin_data('microsoft', $this->identifiant . '.json');
    }

    public function adresse(): string
    {
        return strtolower((string)($this->jetons['adresse'] ?? ''));
    }

    /** Jetons d'une connexion Microsoft vérifiée ($infos : jeton d'identité vérifié). */
    public function adopter(array $r, array $infos): void
    {
        if (empty($r['refresh_token'])) {
            return;  // sans jeton de renouvellement, rien d'utile à garder
        }
        $this->jetons = ['acces' => $r['access_token'], 'renouvellement' => $r['refresh_token'], 'expire' => time() + (int)($r['expires_in'] ?? 3600) - 120,
            'adresse' => strtolower((string)($infos['preferred_username'] ?? $infos['email'] ?? '')), 'tenant' => (string)$infos['tid'],
            'confidentiel' => !empty($r['confidentiel'])];
        ecrire_json($this->chemin(), ['chiffre' => chiffrer(json_encode($this->jetons), 'microsoft')]);
    }

    public function oublier(): void
    {
        @unlink($this->chemin());
        $this->jetons = null;
    }

    private function jeton(): string
    {
        if (!$this->jetons) {
            throw new ErreurMicrosoft('Connectez-vous une fois avec Microsoft (ou liez votre compte dans Paramètres › Sécurité) : '
                . 'les PDF du cabinet se lisent avec votre compte.', ['type' => 'reconnecter']);
        }
        if ($this->jetons['expire'] < time()) {
            try {
                $r = microsoft_jetons(['grant_type' => 'refresh_token', 'refresh_token' => $this->jetons['renouvellement'],
                    'confidentiel' => !empty($this->jetons['confidentiel'])], microsoft_client_id());
            } catch (ErreurMicrosoft $e) {
                if (($e->action['type'] ?? '') === 'demo' || str_starts_with($e->getMessage(), 'Service injoignable')) {
                    throw $e;  // coupure passagère : l'accès reste gardé
                }
                $this->oublier();  // refus définitif (jeton révoqué, mot de passe changé) : reconnexion
                throw new ErreurMicrosoft('Accès Microsoft expiré : reconnectez-vous avec Microsoft.', ['type' => 'reconnecter']);
            }
            $this->jetons = ['acces' => $r['access_token'], 'renouvellement' => $r['refresh_token'] ?? $this->jetons['renouvellement'],
                'expire' => time() + (int)($r['expires_in'] ?? 3600) - 120] + $this->jetons;
            ecrire_json($this->chemin(), ['chiffre' => chiffrer(json_encode($this->jetons), 'microsoft')]);
        }
        return $this->jetons['acces'];
    }

    /** GET Microsoft Graph (lecture seule) ; null si l'élément n'existe pas. */
    public function lire(string $url, array $params = [])
    {
        $url = str_starts_with($url, 'http') ? $url : GRAPH . $url;
        if ($params) {
            $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        }
        for ($essai = 0; $essai < 3; $essai++) {
            [$code, $r, $h] = ms_http('GET', $url, ['Authorization: Bearer ' . $this->jeton()], null, 60);
            if (in_array($code, [429, 503, 504], true) && $essai < 2) {  // limitation de Microsoft : on attend et on réessaie
                sleep(min((int)($h['retry-after'] ?? 3) ?: 3, 10));
                continue;
            }
            if ($code === 404) {
                return null;
            }
            if (in_array($code, [401, 403], true)) {
                throw new ErreurMicrosoft('Votre compte Microsoft n\'a pas accès à ce dossier SharePoint (réglage « pdf_sharepoint »).', ['type' => 'reconnecter']);
            }
            if ($code >= 400) {
                throw new ErreurMicrosoft("SharePoint a refusé la demande ($code) : " . (json_decode($r, true)['error']['message'] ?? mb_substr($r, 0, 200)));
            }
            return json_decode($r, true) ?? [];
        }
        throw new ErreurMicrosoft('Microsoft est saturé : réessayez dans un instant.');
    }

    /** Toutes les pages d'une liste Graph. */
    public function pages(string $url, array $params, int $maximum = 5000): array
    {
        $out = [];
        $r = $this->lire($url, $params);
        while ($r) {
            foreach ($r['value'] ?? [] as $x) {
                $out[] = $x;
                if (count($out) >= $maximum) {
                    return $out;
                }
            }
            $r = !empty($r['@odata.nextLink']) ? $this->lire($r['@odata.nextLink']) : null;
        }
        return $out;
    }
}
