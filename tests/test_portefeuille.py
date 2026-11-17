"""Portefeuille sans ComptaZap : fichier de dossiers (CSV ou tableau copié depuis Excel), déclarations passées importées,
dossiers saisis à la main, « Déclarée » cochée à la main (seulement sans dépôt importé), coordonnées des clients."""
import os

from commun import H, RACINE, ca3, comptazap, lignes

DOSSIERS = (
    "SIREN;Dossier;Régime TVA;Jour limite;Activité;Suivi par;Contact;E-mail;Téléphone;Lien\n"
    "111 111 111;BOULANGERIE UN;CA3 mensuelle;19;Boulangerie;Karim;Paul Un;paul@un.test;01 00 00 00 01;\n"
    "222222222;STUDIO DEUX;CA3 trimestrielle;;Studio;alice;;;;\n"
    "33333333300012;FLEURISTE TROIS;Réel simplifié;;Fleuriste;;;;;\n"
    "444444444;EI QUATRE;Franchise;;;;;;;\n"
    "55555;SIREN COURT;CA3;;;;;;;\n"
    "666666666;REGIME FLOU;on verra;;;;;;;\n"
    "777777777;JOUR FAUX;CA3;40;;;;;;\n"
    "888888888;MAIL FAUX;CA3;;;;;pas-un-mail;;\n"
)


def importer(c, type_, texte, appliquer=True):
    return c.post("/api/tva/fichier", headers=H, json={"type": type_, "texte": texte, "appliquer": appliquer})


def test_fichier_de_dossiers_apercu_puis_import(app):
    alice = app["connecte"]("alice")
    r = importer(alice, "dossiers", DOSSIERS, appliquer=False).json()  # aperçu : rien n'est écrit
    assert (r["applique"], r["retenues"], r["nouveaux"]) == (False, 5, 5)
    assert [e["ligne"] for e in r["erreurs"]] == [6, 7, 8] and "Régime « on verra » inconnu" in r["erreurs"][1]["message"]
    assert any(a["ligne"] == 9 and "e-mail" in a["message"] for a in r["avertissements"])
    assert alice.get("/api/tva?mois=2026-11").json()["lignes"] == []
    r = importer(alice, "dossiers", DOSSIERS).json()
    assert (r["applique"], r["retenues"]) == (True, 5)
    l = lignes(alice)
    assert set(l) == {"111111111", "888888888"}  # mensuelles ; trimestrielle, simplifié, franchise : rien en novembre
    assert (l["111111111"]["date_limite"], l["111111111"]["source"], l["111111111"]["qui"], l["111111111"]["email"]) == ("2026-11-19", "manuel", "karim", "paul@un.test")
    assert l["888888888"]["date_limite"] == "2026-11-24" and l["888888888"]["email"] == ""  # sans jour : le 24 ; e-mail faux laissé vide
    assert "333333333" in {x["siren"] for x in alice.get("/api/tva?mois=2026-11").json()["sans"]}  # SIRET : SIREN en tête
    assert lignes(alice, "2027-01")["222222222"]["libelle"] == "CA3 octobre – décembre 2026"
    assert lignes(alice, "2026-12")["333333333"]["type"] == "ACOMPTE"
    # Réimport : mis à jour, jamais en double ; une case vide ne vide rien
    r = importer(alice, "dossiers", "SIREN;Dossier;Régime TVA;Jour limite;E-mail\n111111111;BOULANGERIE UN;CA3;21;\n").json()
    assert (r["nouveaux"], r["mis_a_jour"]) == (0, 1)
    l = lignes(alice)["111111111"]
    assert (l["date_limite"], l["email"]) == ("2026-11-23", "paul@un.test")
    assert alice.get("/api/sources").json()["manuel"] == {"dossiers": 5, "declarations": 0}


def test_tableau_colle_depuis_excel_et_csv_windows(app):
    """Cellules copiées depuis Excel (tabulations), et CSV enregistré par Excel en Windows-1252 avec virgules."""
    alice = app["connecte"]("alice")
    colle = "Nom\tSIREN\tRégime\tJour\n" "SARL TABLEUR\t123456789\tCA3\t15\n"
    assert importer(alice, "dossiers", colle).json()["retenues"] == 1
    assert lignes(alice)["123456789"]["date_limite"] == "2026-11-16"  # 15 novembre 2026 : dimanche
    windows = "SIREN,Dossier,Régime TVA\r\n987654321,CAFÉ ÉTÉ,Réel normal\r\n".encode("cp1252").decode("latin-1")
    assert importer(alice, "dossiers", windows).json()["retenues"] == 1
    assert lignes(alice)["987654321"]["nom"] == "CAFÉ ÉTÉ"
    r = importer(alice, "dossiers", "Nom;Régime\nX;CA3\n")
    assert r.status_code == 422 and "SIREN" in r.json()["erreur"]
    assert importer(alice, "inconnu", "a;b\n1;2\n").status_code == 422


def test_declarations_passees_font_foi(app):
    """Déclarations importées d'un fichier : elles fixent le jour habituel et la périodicité, et « Déclarée » vient d'elles
    (lecture seule) ; sans elles, « Déclarée » se coche à la main pour un dossier saisi."""
    alice, karim = app["connecte"]("alice"), app["connecte"]("karim")
    importer(alice, "dossiers", "SIREN;Dossier;Régime TVA;Jour limite\n111111111;SAS UN;CA3;24\n222222222;SAS DEUX;CA3;24\n")
    decl = ("SIREN;Formulaire;Début de période;Fin de période;Date limite;Date de dépôt;Montant;Crédit\n"
            "111111111;3310-CA3;01/09/2026;30/09/2026;16/10/2026;14/10/2026;1 250,00;\n"
            "111111111;CA3;01/08/2026;31/08/2026;16/09/2026;10/09/2026;980;\n"
            "111111111;CA3;01/10/2026;31/10/2026;16/11/2026;12/11/2026;310;oui\n"
            "111111111;CA3;01/10/2026;31/10/2026;16/11/2026;12/11/2026;310;oui\n"  # doublon : gardé une fois
            "999999999;CA3;01/10/2026;31/10/2026;16/11/2026;12/11/2026;10;\n"   # dossier pas encore créé : gardé, signalé
            "111111111;CA4;;30/09/2026;;14/10/2026;;\n")
    r = importer(alice, "declarations", decl).json()
    assert (r["retenues"], [e["ligne"] for e in r["erreurs"]]) == (4, [7])
    assert any("999999999" in a["message"] for a in r["avertissements"])
    l = lignes(alice)
    un = l["111111111"]
    assert (un["date_limite"], un["fait"], un["manuel"], un["depot"]["source"], un["depot"]["credit"]) == ("2026-11-16", True, False, "fichier", True)
    m = {"siren": "111111111", "mois": "2026-11", "champ": "depose"}
    r = alice.post("/api/tva/suivi", headers=H, json={**m, "valeur": {"type": "CA3", "le": "2026-11-20"}})
    assert r.status_code == 409 and "importées" in r.json()["erreur"]  # déjà dans les déclarations importées : lecture seule
    # Dossier saisi sans déclaration : Karim coche « Déclarée », Alice le voit, puis l'annule
    deux = {"siren": "222222222", "mois": "2026-11", "champ": "depose"}
    assert l["222222222"]["manuel"] is True and l["222222222"]["depot"] is None
    assert karim.post("/api/tva/suivi", headers=H, json={**deux, "valeur": {"type": "CA3", "le": "2026-11-25"}}).status_code == 200
    d = lignes(alice)["222222222"]
    assert (d["fait"], d["statut"], d["depot"]["source"], d["depot"]["en_retard"], d["alerte"]) == (True, "declare", "manuel", True, "deposee_en_retard")
    assert "Karim" in d["depot"]["mode"]
    assert alice.post("/api/tva/suivi", headers=H, json={**deux, "valeur": {"type": "ACOMPTE", "le": "2026-11-25"}}).status_code == 422
    assert alice.post("/api/tva/suivi", headers=H, json={**deux, "valeur": {"type": "CA3", "le": "pas une date"}}).status_code == 422
    assert alice.post("/api/tva/suivi", headers=H, json={**deux, "valeur": {"type": "CA3", "le": ""}}).status_code == 200
    assert lignes(alice)["222222222"]["fait"] is False
    j = alice.get("/api/tva/dossier?siren=222222222").json()["journal"]
    assert [(x["champ"], x["avant"], x["apres"], x["par"]) for x in j[:2]] == [("depose", "CA3 2026-11-25", "", "Alice Martin"),
                                                                              ("depose", "", "CA3 2026-11-25", "Karim Benali")]


def test_dossier_saisi_a_la_main(app):
    alice = app["connecte"]("alice")
    nouveau = {"siren": "123 456 789", "nom": "SAS SAISIE", "regime": "CA3", "jour": "21", "activite": "Conseil", "email": "x@saisie.test"}
    r = alice.post("/api/tva/dossier", headers=H, json=nouveau)
    assert r.status_code == 200 and r.json()["nouveau"] is True
    l = lignes(alice)["123456789"]
    assert (l["nom"], l["date_limite"], l["regime"], l["email"]) == ("SAS SAISIE", "2026-11-23", "CA3 mensuelle", "x@saisie.test")
    r = alice.post("/api/tva/dossier", headers=H, json={**nouveau, "regime": "", "jour": "0", "email": "faux", "lien": "ftp://x"})
    assert r.status_code == 422 and set(r.json()["champs"]) == {"regime", "jour", "email", "lien"}
    assert alice.post("/api/tva/dossier", headers=H, json={**nouveau, "regime": "RSI", "modification": True}).json()["nouveau"] is False
    assert "123456789" not in lignes(alice) and lignes(alice, "2026-12")["123456789"]["type"] == "ACOMPTE"
    f = alice.get("/api/tva/dossier?siren=123456789").json()
    assert (f["source"], f["regime_code"], f["jour"], f["activite"]) == ("manuel", "RSI", 21, "Conseil")
    assert [x["champ"] for x in f["journal"]] == ["dossier", "dossier_cree"]
    # Un dossier de ComptaZap ne se recrée pas à la main
    comptazap(app["dossier"], [{"siren": "111111111", "nom": "SARL CZ", "regime": "Réel normal"}], [])
    assert alice.post("/api/tva/dossier", headers=H, json={**nouveau, "siren": "111111111"}).status_code == 409
    # Retiré : n'apparaît plus, son historique reste
    assert alice.post("/api/tva/dossier/retirer", headers=H, json={"siren": "123456789"}).status_code == 200
    assert "123456789" not in lignes(alice, "2026-12")
    assert alice.post("/api/tva/dossier/retirer", headers=H, json={"siren": "123456789"}).status_code == 404


def test_coordonnees_de_tous_les_dossiers(app):
    """Contact, e-mail, téléphone, lien : saisis dans la fiche, pour un dossier de ComptaZap aussi ; repris d'un fichier."""
    alice = app["connecte"]("alice")
    comptazap(app["dossier"], [{"siren": "111111111", "nom": "SARL CZ", "regime": "Réel normal"}],
              [ca3("111111111", "2026-09", "21/10/2026", "07/10/2026 10:00:00")])
    c = {"siren": "111111111", "contact": "Nadia", "email": "nadia@cz.test", "telephone": "01 00 00 00 00", "lien": "https://compta.test/d/1"}
    assert alice.post("/api/tva/coordonnees", headers=H, json=c).status_code == 200
    l = lignes(alice)["111111111"]
    assert (l["email"], l["lien"]) == ("nadia@cz.test", "https://compta.test/d/1")
    assert alice.post("/api/tva/coordonnees", headers=H, json=c).json()["inchange"] is True
    r = alice.post("/api/tva/coordonnees", headers=H, json={**c, "email": "nadia@"})
    assert r.status_code == 422 and "email" in r.json()["champs"]
    assert alice.post("/api/tva/coordonnees", headers=H, json={**c, "siren": "999999999"}).status_code == 404
    # Fichier de dossiers : pour un dossier de ComptaZap, seules les coordonnées sont reprises
    r = importer(alice, "dossiers", "SIREN;Dossier;Régime TVA;E-mail\n111111111;AUTRE NOM;Franchise;compta@cz.test\n").json()
    assert r["retenues"] == 1 and r["nouveaux"] == 0 and "coordonnées" in r["avertissements"][0]["message"]
    f = alice.get("/api/tva/dossier?siren=111111111").json()
    assert (f["nom"], f["source"], f["coordonnees"]["email"], f["coordonnees"]["contact"]) == ("SARL CZ", "comptazap", "compta@cz.test", "Nadia")
    assert f["journal"][0]["champ"] == "coordonnees"


def test_fichiers_d_exemple(app):
    """Les fichiers de exemples/ s'importent sans erreur et donnent un mois de travail."""
    alice = app["connecte"]("alice")
    lire = lambda n: open(os.path.join(RACINE, "exemples", n), encoding="utf-8-sig").read()
    r = importer(alice, "dossiers", lire("dossiers.csv")).json()
    assert (r["retenues"], r["erreurs"]) == (6, [])
    r = importer(alice, "declarations", lire("declarations.csv")).json()
    assert (r["retenues"], r["erreurs"]) == (8, [])
    l = lignes(alice)
    assert l["000001016"]["date_limite"] == "2026-11-19" and l["000001024"]["date_limite"] == "2026-11-23"
    assert l["000001065"]["lien"].startswith("https://")
    assert "000001032" in lignes(alice, "2027-01") and lignes(alice, "2027-05")["000001040"]["type"] == "CA12"
