"""Mode démo (DEMO=1) : le serveur démarre, crée seul ses données fictives (dates autour d'aujourd'hui), connecte demo / demo,
et ne fait AUCUN appel vers l'extérieur, même avec tous les services réglés (ils sont pointés ici vers un faux serveur qui
compte ce qu'il reçoit)."""
import datetime
import json
import os
import re
import threading
from http.server import ThreadingHTTPServer

from commun import EXT, H, Client, FauxExterieur, appel, demarrer_serveur, port_libre


def test_demo_hors_ligne_avec_donnees_fictives(tmp_path):
    ext = ThreadingHTTPServer(("127.0.0.1", port_libre()), FauxExterieur)
    threading.Thread(target=ext.serve_forever, daemon=True).start()
    base = f"http://127.0.0.1:{ext.server_port}"
    env = {k: v for k, v in os.environ.items() if not k.startswith("SUIVI_TVA_")}
    env.update(DEMO="1", SUIVI_TVA_DATA=str(tmp_path / "data-demo"), SUIVI_TVA_MICROSOFT_CLIENT_ID="00000000-aaaa-bbbb-cccc-000000000001",
               SUIVI_TVA_AUTORITE=f"{base}/common/oauth2/v2.0", SUIVI_TVA_GRAPH=base, SUIVI_TVA_PENNYLANE=base, SUIVI_TVA_PENNYLANE_JETON="jeton",
               SUIVI_TVA_PDF_SHAREPOINT="https://exemple.sharepoint.test/sites/cabinet/Documents/SAUVEGARDE")
    EXT["appels"].clear()
    p, url = demarrer_serveur(env)
    try:
        c = Client(url)
        o = c.get("/api/connexion/options").json()
        assert (o["demo"], o["microsoft"], o["mot_de_passe"]) == (True, False, True)  # Microsoft jamais proposé en démo
        assert c.post("/api/connexion", headers=H, json={"identifiant": "demo", "mot_de_passe": "demo"}).status_code == 200
        auto = Client(url)
        assert auto.get("/?demo", allow_redirects=False).status_code == 302 and auto.get("/api/moi").json()["nom"] == "Alice Martin"

        d = c.get("/api/tva").json()
        assert d["mois"] == datetime.date.today().strftime("%Y-%m") and d["demo"] is True
        assert d["personnes"] == {"demo": "Alice Martin", "karim": "Karim Benali"}
        dossiers = {l["siren"] for l in d["lignes"]} | {x["siren"] for x in d["sans"]}
        assert 15 <= len(dossiers) <= 25 and all(s.startswith("000") for s in dossiers)  # SIREN inventés
        assert {l["source"] for l in d["lignes"]} == {"comptazap", "manuel"} and len(d["sources"]) == 2
        assert {l["type"] for l in d["lignes"]} >= {"CA3", "CA12"}
        assert d["chiffres"]["declarees"] >= 3 and {l["statut"] for l in d["lignes"]} >= {"declare", "a_reviser", "attente_pieces", "pret"}
        if datetime.date.today().day >= 7:  # assez tôt dans le mois, rien ne peut encore être en retard
            assert d["chiffres"]["retard"] >= 1
        assert any(l["notes"] for l in d["lignes"]) and any(l["depot"] and l["depot"]["source"] == "manuel" for l in d["lignes"])
        f = c.get(f"/api/tva/dossier?siren={d['lignes'][0]['siren']}").json()
        assert f["declarations"] and f["journal"]
        assert all(e["email"].endswith(".test") for e in d["lignes"] if e["email"])

        # Ce qui sortirait vers l'extérieur répond « Mode démo » ; le travail local, lui, marche
        r = c.get("/api/tva/pdf", params={"siren": d["lignes"][0]["siren"], "formulaire": "3310CA3", "debut": "01/10/2026", "fin": "31/10/2026"})
        assert r.status_code == 409 and r.json()["erreur"].startswith("Mode démo")
        r = c.post("/api/mot-de-passe", headers=H, json={"ancien": "demo", "nouveau": "Un-Nouveau-Mot-De-Passe-1!"})
        assert r.status_code == 409 and r.json()["erreur"].startswith("Mode démo")
        assert c.get("/api/microsoft/connexion", allow_redirects=False).status_code == 200
        s = c.get("/api/sources").json()
        assert s["demo"] is True and s["pennylane"]["dossiers"] == 0
        assert c.post("/api/tva/suivi", headers=H, json={"siren": d["lignes"][0]["siren"], "mois": d["mois"], "champ": "note", "valeur": "Essai"}).status_code == 200
        assert c.post("/api/tva/dossier", headers=H, json={"siren": "000099999", "nom": "ESSAI DEMO", "regime": "CA3"}).status_code == 200
        assert EXT["appels"] == []  # rien n'est sorti
    finally:
        p.terminate()
        ext.shutdown()
    # Données fictives seulement dans le dossier de démo
    assert os.path.isfile(tmp_path / "data-demo" / "tva" / "suivi.json")
    texte = "".join(open(os.path.join(r, n), encoding="utf-8", errors="ignore").read() for r, _, fs in os.walk(tmp_path) for n in fs if n.endswith(".json"))
    assert not re.search(r"@(?!\S+\.test\b)\S+\.(fr|com)\b", texte)  # aucune vraie adresse


def test_http_refuse_en_demo(tmp_path):
    """La seule sortie réseau du code (http()) refuse tout en démo, avant même d'essayer."""
    env = {k: v for k, v in os.environ.items() if not k.startswith("SUIVI_TVA_")}
    env.update(DEMO="1", SUIVI_TVA_DATA=str(tmp_path))
    r = appel("http", "GET", "http://127.0.0.1:9/", env=env)
    assert r["exception"] == "ErreurReseau" and r["message"].startswith("Mode démo")
    assert appel("demo_siren", 1, env=env) == "000000018"
