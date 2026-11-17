"""Comptes et connexion (mots de passe, essais ratés, sessions, en-tête X-Suivi), connexion avec Microsoft (faux Microsoft
local : jeton signé vérifié, liaison automatique par le domaine), PDF dans SharePoint et liens Pennylane (faux Graph,
faux Pennylane)."""
import json
import os
import subprocess
from urllib.parse import parse_qs, urlparse

from commun import EXT, H, PHP, RACINE, avec_curl, ca3, comptazap, lignes


def test_comptes_crees_par_le_script(app, serveur):
    assert set(app["mdp"]) == {"alice", "karim"}
    comptes = json.load(open(os.path.join(app["dossier"], "comptes.json"), encoding="utf-8"))
    assert comptes["alice"]["nom"] == "Alice Martin" and comptes["alice"]["hash"].startswith("$")  # haché, jamais en clair
    r = subprocess.run([PHP, "outils/initialiser.php", "--json"], cwd=RACINE, env=serveur["env"], capture_output=True, text=True, check=True)
    assert json.loads(r.stdout) == []  # déjà créés : rien n'est touché
    sans = dict(serveur["env"], SUIVI_TVA_COMPTES="")
    r = subprocess.run([PHP, "outils/initialiser.php"], cwd=RACINE, env=sans, capture_output=True, text=True)
    assert r.returncode == 1 and "comptes" in r.stdout


def test_connexion_par_mot_de_passe(app):
    c = app["client"]()
    assert c.get("/api/tva").status_code == 401
    assert c.post("/api/connexion", json={"identifiant": "alice", "mot_de_passe": app["mdp"]["alice"]}).status_code == 403  # sans X-Suivi
    for _ in range(5):
        assert c.post("/api/connexion", headers=H, json={"identifiant": "alice", "mot_de_passe": "faux"}).status_code == 401
    assert c.post("/api/connexion", headers=H, json={"identifiant": "alice", "mot_de_passe": app["mdp"]["alice"]}).status_code == 429  # bloqué
    journal = [json.loads(l) for l in open(os.path.join(app["dossier"], "journal-securite.jsonl"), encoding="utf-8")]
    assert [x["evt"] for x in journal].count("connexion_refusee") == 5


def test_mot_de_passe_et_sessions(app):
    alice = app["connecte"]("alice")
    autre = app["connecte"]("alice")
    assert alice.get("/api/moi").json()["nom"] == "Alice Martin"
    r = alice.post("/api/mot-de-passe", headers=H, json={"ancien": app["mdp"]["alice"], "nouveau": "court"})
    assert r.status_code == 422 and "nouveau" in r.json()["champs"]
    r = alice.post("/api/mot-de-passe", headers=H, json={"ancien": app["mdp"]["alice"], "nouveau": "Alice-Martin-2026!x"})
    assert r.status_code == 422  # contient le nom
    assert alice.post("/api/mot-de-passe", headers=H, json={"ancien": app["mdp"]["alice"], "nouveau": "Trois-Pommes-sur-1-Etagere!"}).status_code == 200
    assert alice.get("/api/moi").status_code == 200   # cette session reste ouverte
    assert autre.get("/api/moi").status_code == 401   # les autres sont fermées
    s = alice.get("/api/securite").json()
    assert [x["evt"] for x in s["journal"]][:2] == ["mot_de_passe_change", "connexion"]
    assert alice.post("/api/deconnexion", headers=H).status_code == 200 and alice.get("/api/moi").status_code == 401


@avec_curl
def test_connexion_microsoft_puis_pdf_et_pennylane(app):
    """Connexion avec Microsoft : le compte au domaine du cabinet se lie tout seul ; son accès sert ensuite à ouvrir le PDF de la
    déclaration dans la sauvegarde SharePoint de ComptaZap. Liens Pennylane retrouvés par le SIREN."""
    o = app["client"]().get("/api/connexion/options").json()
    assert (o["microsoft"], o["mot_de_passe"]) == (True, True)
    c = app["client"]()
    r = c.get("/api/microsoft/connexion", allow_redirects=False)
    assert r.status_code == 302
    q = parse_qs(urlparse(r.headers["Location"]).query)
    assert q["code_challenge_method"] == ["S256"] and "Files.Read.All" in q["scope"][0] and "/organizations/" in r.headers["Location"]
    EXT.update(nonce=q["nonce"][0], adresse="alice.martin@cabinet-exemple.fr", nom="Alice Martin")
    r = c.get("/", params={"code": "c1", "state": q["state"][0]})
    assert 'url=/"' in r.text, r.text[:300]
    moi = c.get("/api/moi").json()
    assert (moi["identifiant"], moi["methode"], moi["mfa"]) == ("alice", "microsoft", True)
    assert c.get("/api/securite").json()["microsoft"]["adresse"] == "alice.martin@cabinet-exemple.fr"
    # Un état inconnu ou rejoué ne connecte personne
    d = app["client"]()
    assert d.get("/", params={"code": "c1", "state": q["state"][0]}).status_code == 200 and d.get("/api/moi").status_code == 401
    # PDF : la déclaration initiale de la bonne période
    comptazap(app["dossier"], [{"siren": "111111111", "nom": "SARL UN", "regime": "Réel normal"}],
              [ca3("111111111", "2026-09", "21/10/2026", "07/10/2026 10:00:00")])
    r = c.get("/api/tva/pdf", params={"siren": "111111111", "formulaire": "3310CA3", "debut": "01/09/2026", "fin": "30/09/2026", "depot": "07/10/2026 10:00:00"})
    assert r.status_code == 200 and r.json()["url"] == "https://sp.test/init.pdf"
    r = c.get("/api/tva/pdf", params={"siren": "111111111", "formulaire": "3310CA3", "debut": "01/08/2026", "fin": "31/08/2026", "depot": ""})
    assert r.status_code == 404
    # Karim (mot de passe, sans Microsoft) : message clair
    r = app["connecte"]("karim").get("/api/tva/pdf", params={"siren": "111111111", "formulaire": "3310CA3", "debut": "01/09/2026", "fin": "30/09/2026"})
    assert r.status_code == 409 and "Microsoft" in r.json()["erreur"]
    # Pennylane : lien du dossier retrouvé par son SIREN
    d = c.get("/api/tva?mois=2026-10").json()
    assert d["pennylane"] == {"111111111": "https://app.pennylane.com/companies/4242"} and d["pdf"] is True
    s = c.get("/api/sources").json()
    assert (s["sharepoint"]["compte"], s["pennylane"]["dossiers"], s["microsoft"]["lie"]) == ("alice.martin@cabinet-exemple.fr", 1, True)
    # Mode « Microsoft seulement » : le mot de passe ne suffit plus
    assert c.post("/api/securite/mode", headers=H, json={"mode": "microsoft"}).status_code == 200
    assert app["client"]().post("/api/connexion", headers=H, json={"identifiant": "karim", "mot_de_passe": app["mdp"]["karim"]}).status_code == 403
    assert c.post("/api/securite/mode", headers=H, json={"mode": ""}).status_code == 200


@avec_curl
def test_compte_microsoft_inconnu_refuse(app):
    c = app["client"]()
    q = parse_qs(urlparse(c.get("/api/microsoft/connexion", allow_redirects=False).headers["Location"]).query)
    EXT.update(nonce=q["nonce"][0], adresse="quelquun@autre-domaine.test", nom="Quelqu'un")
    r = c.get("/", params={"code": "c1", "state": q["state"][0]})
    assert "microsoft=inconnu" in r.text and c.get("/api/moi").status_code == 401


def test_sans_service_exterieur_rien_ne_casse(app, serveur, tmp_path):
    """Installation sans Microsoft, SharePoint ni Pennylane : tout marche, les services disent « non configuré »."""
    from commun import Client, demarrer_serveur
    env = {k: v for k, v in serveur["env"].items() if not k.startswith("SUIVI_TVA_")}
    env.update(SUIVI_TVA_DATA=str(tmp_path), SUIVI_TVA_COMPTES="alice:Alice Martin")
    mdp = json.loads(subprocess.run([PHP, "outils/initialiser.php", "--json"], cwd=RACINE, env=env, capture_output=True, text=True, check=True).stdout)
    p, url = demarrer_serveur(env)
    try:
        c = Client(url)
        assert c.get("/api/connexion/options").json()["microsoft"] is False
        assert c.post("/api/connexion", headers=H, json={"identifiant": "alice", "mot_de_passe": mdp["alice"]}).status_code == 200
        s = c.get("/api/sources").json()
        assert (s["microsoft"]["configure"], s["sharepoint"]["configure"], s["pennylane"]["configure"]) == (False, False, False)
        assert c.post("/api/tva/dossier", headers=H, json={"siren": "123456789", "nom": "SAS SEULE", "regime": "CA3", "jour": "20"}).status_code == 200
        d = c.get("/api/tva?mois=2026-11").json()
        assert (d["pdf"], d["pennylane"], lignes(c)["123456789"]["date_limite"]) == (False, {}, "2026-11-20")
        assert c.get("/api/tva/pdf?siren=123456789").status_code == 409
        assert c.get("/api/microsoft/connexion", allow_redirects=False).status_code == 200  # page qui renvoie « indisponible »
    finally:
        p.terminate()
