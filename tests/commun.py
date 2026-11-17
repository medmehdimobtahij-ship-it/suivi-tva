"""Commun aux tests : vrai serveur PHP (php -S) sur des données temporaires, comptes créés par outils/initialiser.php, et un faux
« extérieur » local (Microsoft : connexion et clés ; Microsoft Graph : SharePoint ; Pennylane) qui note chaque appel reçu.
PHP : variable d'environnement PHP (chemin de php.exe), sinon « php » du PATH."""
import base64
import json
import os
import shutil
import socket
import subprocess
import tempfile
import threading
import time
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import parse_qs, unquote, urlparse

import pytest
import requests

RACINE = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
PHP = os.environ.get("PHP") or "php"
H = {"X-Suivi": "1"}
COMPTES = "alice:Alice Martin,karim:Karim Benali"
CLIENT_ID = "00000000-aaaa-bbbb-cccc-000000000001"   # application Microsoft fictive
TENANT = "00000000-1111-2222-3333-000000000002"      # organisation Microsoft fictive
# curl sert seulement aux services extérieurs (connexion Microsoft, SharePoint, Pennylane) : sans lui, ces tests-là sont sautés
CURL = subprocess.run([PHP, "-r", "echo function_exists('curl_init') ? 1 : 0;"], capture_output=True, text=True).stdout.strip() == "1"
avec_curl = pytest.mark.skipif(not CURL, reason="PHP sans curl : services extérieurs non testés ici (ils le sont en CI)")


def port_libre():
    s = socket.socket()
    s.bind(("127.0.0.1", 0))
    p = s.getsockname()[1]
    s.close()
    return p


def appel(fonction, *args, env=None):
    """Appelle une fonction PHP (tests/appel.php) et rend son résultat ; {"exception", "message"} si elle lève."""
    r = subprocess.run([PHP, "tests/appel.php"], cwd=RACINE, input=json.dumps({"f": fonction, "args": list(args)}), capture_output=True,
                       text=True, encoding="utf-8", env=env or dict(os.environ, SUIVI_TVA_DATA=tempfile.mkdtemp(prefix="suivi-tva-appel-")))
    assert r.returncode == 0, r.stderr
    d = json.loads(r.stdout)
    return d.get("r", d)


# ---------- Faux extérieur : Microsoft (jetons, clés), Graph (SharePoint), Pennylane ----------
EXT = {"appels": []}


def b64u(o):
    return base64.urlsafe_b64encode(o).decode().rstrip("=")


def _cle():
    from cryptography.hazmat.primitives.asymmetric import rsa
    EXT.setdefault("cle", rsa.generate_private_key(public_exponent=65537, key_size=2048))
    return EXT["cle"]


def id_token(adresse, nom):
    from cryptography.hazmat.primitives import hashes
    from cryptography.hazmat.primitives.asymmetric import padding
    t = int(time.time())
    infos = {"aud": CLIENT_ID, "iss": f"https://login.microsoftonline.com/{TENANT}/v2.0", "tid": TENANT, "oid": "oid-" + adresse,
             "preferred_username": adresse, "name": nom, "iat": t, "nbf": t, "exp": t + 3600, "nonce": EXT.get("nonce", ""), "amr": ["pwd", "mfa"]}
    debut = b64u(json.dumps({"alg": "RS256", "kid": "cle1", "typ": "JWT"}).encode()) + "." + b64u(json.dumps(infos).encode())
    return debut + "." + b64u(_cle().sign(debut.encode(), padding.PKCS1v15(), hashes.SHA256()))


class FauxExterieur(BaseHTTPRequestHandler):
    def log_message(self, *a):
        pass

    def repondre(self, code, corps):
        data = json.dumps(corps).encode()
        self.send_response(code)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(data)))
        self.end_headers()
        self.wfile.write(data)

    def do_POST(self):
        brut = self.rfile.read(int(self.headers.get("Content-Length") or 0)).decode()
        EXT["appels"].append(("POST", self.path))
        q = parse_qs(brut)
        if self.path.endswith("/token") and q.get("grant_type") == ["authorization_code"] and q.get("code") == ["c1"] and q.get("code_verifier"):
            return self.repondre(200, {"access_token": "acces1", "refresh_token": "renouv1", "expires_in": 3600,
                                       "id_token": id_token(EXT.get("adresse", "alice.martin@cabinet-exemple.fr"), EXT.get("nom", "Alice Martin"))})
        self.repondre(400, {"error": "invalid_grant", "error_description": "AADSTS70008: expired"})

    def do_GET(self):
        EXT["appels"].append(("GET", self.path))
        u = urlparse(self.path)
        chemin = unquote(u.path)
        if chemin.endswith("/discovery/v2.0/keys"):  # clés publiques de signature
            n = _cle().public_key().public_numbers()
            entier = lambda v: b64u(v.to_bytes((v.bit_length() + 7) // 8, "big"))
            return self.repondre(200, {"keys": [{"kty": "RSA", "kid": "cle1", "use": "sig", "n": entier(n.n), "e": entier(n.e)}]})
        if chemin.startswith("/firm/v1/companies"):  # Pennylane : dossiers du cabinet
            if self.headers.get("Authorization") != "Bearer jeton-pennylane-test":
                return self.repondre(401, {"error": "jeton"})
            return self.repondre(200, {"items": [{"id": 4242, "siren": "111 111 111", "name": "SARL UN"}], "total_pages": 1})
        if self.headers.get("Authorization") != "Bearer acces1":
            return self.repondre(401, {"error": {"message": "jeton"}})
        if chemin.startswith("/shares/") and chemin.endswith("/driveItem"):  # dossier de la sauvegarde ComptaZap
            return self.repondre(200, {"id": "racine", "name": "SAUVEGARDE COMPTAZAP", "folder": {}, "parentReference": {"driveId": "d1"}})
        if chemin == "/drives/d1/items/racine/children":
            return self.repondre(200, {"value": [{"id": "c1", "name": "SARL UN - 111 111 111", "folder": {}}]})
        if chemin == "/drives/d1/items/c1:/Fiscal/Déclarations TVA:/children":
            return self.repondre(200, {"value": [
                {"name": "SARL UN-3310CA3-Déclaration rectificative-01_09_2026-30_09_2026-20_10_2026 09_00_00.pdf", "file": {}, "webUrl": "https://sp.test/rect.pdf"},
                {"name": "SARL UN-3310CA3-Déclaration initiale-01_09_2026-30_09_2026-07_10_2026 10_00_00.pdf", "file": {}, "webUrl": "https://sp.test/init.pdf"}]})
        self.repondre(404, {"error": {"message": "inconnu"}})


def demarrer_serveur(env):
    port = port_libre()
    p = subprocess.Popen([PHP, "-S", f"127.0.0.1:{port}", "-t", "public", "public/routeur.php"], cwd=RACINE, env=env,
                         stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    url = f"http://127.0.0.1:{port}"
    for _ in range(100):
        try:
            requests.get(url + "/api/connexion/options", timeout=1)
            break
        except requests.ConnectionError:
            time.sleep(0.1)
    return p, url


def env_reel(dossier, ext_port):
    """Installation réelle : comptes du réglage, et (si curl) tous les services extérieurs branchés sur le faux extérieur."""
    env = {k: v for k, v in os.environ.items() if not k.startswith("SUIVI_TVA_") and k != "DEMO"}
    env.update(SUIVI_TVA_DATA=dossier, SUIVI_TVA_COMPTES=COMPTES)
    if CURL:
        base = f"http://127.0.0.1:{ext_port}"
        env.update(SUIVI_TVA_MICROSOFT_CLIENT_ID=CLIENT_ID, SUIVI_TVA_AUTORITE=f"{base}/common/oauth2/v2.0", SUIVI_TVA_GRAPH=base,
                   SUIVI_TVA_PENNYLANE=base, SUIVI_TVA_PENNYLANE_JETON="jeton-pennylane-test", SUIVI_TVA_DOMAINE="cabinet-exemple.fr",
                   SUIVI_TVA_PDF_SHAREPOINT="https://exemple.sharepoint.test/sites/cabinet/Documents partages/SAUVEGARDE COMPTAZAP")
    return env


@pytest.fixture(scope="session")
def serveur():
    ext = ThreadingHTTPServer(("127.0.0.1", port_libre()), FauxExterieur)
    threading.Thread(target=ext.serve_forever, daemon=True).start()
    dossier = tempfile.mkdtemp(prefix="suivi-tva-")
    env = env_reel(dossier, ext.server_port)
    p, url = demarrer_serveur(env)
    yield {"url": url, "env": env, "dossier": dossier, "ext": ext}
    p.terminate()
    ext.shutdown()
    shutil.rmtree(dossier, ignore_errors=True)


class Client(requests.Session):
    def __init__(self, base):
        super().__init__()
        self.base = base

    def request(self, methode, url, *a, **k):
        return super().request(methode, url if url.startswith("http") else self.base + url, *a, **k)


@pytest.fixture()
def app(serveur):
    """Données remises à zéro, comptes recréés (mots de passe provisoires) ; app['connecte']('alice') : client connecté."""
    dossier = serveur["dossier"]
    for n in os.listdir(dossier):
        chemin = os.path.join(dossier, n)
        shutil.rmtree(chemin) if os.path.isdir(chemin) else os.remove(chemin)
    mdp = json.loads(subprocess.run([PHP, "outils/initialiser.php", "--json"], cwd=RACINE, env=serveur["env"], capture_output=True,
                                    text=True, check=True).stdout)
    EXT["appels"].clear()

    def connecte(qui):
        c = Client(serveur["url"])
        r = c.post("/api/connexion", headers=H, json={"identifiant": qui, "mot_de_passe": mdp[qui]})
        assert r.status_code == 200, r.text
        return c

    return {"mdp": mdp, "client": lambda: Client(serveur["url"]), "connecte": connecte, "dossier": dossier, "url": serveur["url"]}


def comptazap(dossier, obligations, declarations, source="alice", paiements=None):
    """Écrit un import ComptaZap tel que le serveur le range (data/tva/comptazap-<personne>.json)."""
    os.makedirs(os.path.join(dossier, "tva"), exist_ok=True)
    with open(os.path.join(dossier, "tva", f"comptazap-{source}.json"), "w", encoding="utf-8") as f:
        json.dump({"recu_le": "2026-11-13T10:00", "par": source, "obligations": obligations, "declarations": declarations,
                   "paiements": paiements or []}, f, ensure_ascii=False)


def ca3(siren, mois, limite, depot=None, montant=100, credit=False, nom="SAS TEST", debut=None):
    """CA3 du mois « 2026-09 » ; limite « 21/10/2026 » ; depot « 07/10/2026 10:00:00 »."""
    a, m = mois.split("-")
    fin = {"02": "28", "04": "30", "06": "30", "09": "30", "11": "30"}.get(m, "31")
    return {"siren": siren, "rof": "TVA1", "client_name": nom, "periode_debut": debut or f"01/{m}/{a}", "periode_fin": f"{fin}/{m}/{a}",
            "regime": "Mini-réel", "type_depot": "Déclaration initiale", "mode_transmission": "EDI", "date_depot": depot,
            "date_limite_depot": limite, "montant": montant, "is_credit": 1 if credit else 0, "numero_formulaire": "3310CA3"}


def lignes(c, mois="2026-11"):
    return {l["siren"]: l for l in c.get(f"/api/tva?mois={mois}").json()["lignes"]}
