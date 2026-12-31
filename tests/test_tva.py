"""Suivi TVA avec ComptaZap : échéances (CA3 mensuelle, trimestrielle, réel simplifié, jour ouvré), « Déclarée » d'après les
déclarations importées, import tel que l'envoie le navigateur, suivi à deux sans écrasement (409), journal."""
from commun import H, ca3, comptazap, lignes


def test_echeances_et_declaree(app):
    alice = app["connecte"]("alice")
    comptazap(app["dossier"], [
        {"siren": "111111111", "nom": "SARL VINGT-ET-UN", "regime": "Minirèel"},          # jour de base 21 (21/11/2026 = samedi)
        {"siren": "222222222", "nom": "SAS DEJA DECLAREE", "regime": "Minirèel"},
        {"siren": "333333333", "nom": "SAS TRIMESTRIELLE", "regime": "Réel normal"},
        {"siren": "444444444", "nom": "SAS SIMPLIFIE", "regime": "Réel simplifié d'imposition"},
        {"siren": "555555555", "nom": "EI FRANCHISE", "regime": "Franchise en base"},
    ], [
        ca3("111111111", "2026-09", "21/10/2026", "07/10/2026 10:00:00"), ca3("111111111", "2026-08", "21/09/2026", "10/09/2026 10:00:00"),
        ca3("222222222", "2026-09", "26/10/2026", "15/10/2026 10:00:00"), ca3("222222222", "2026-08", "24/09/2026", "15/09/2026 10:00:00"),
        ca3("222222222", "2026-10", "24/11/2026", "09/11/2026 11:12:00", montant=450),
        ca3("333333333", "2026-09", "21/10/2026", "16/10/2026 10:00:00", debut="01/07/2026"),  # juillet – septembre
    ])
    l = lignes(alice)
    assert set(l) == {"111111111", "222222222"}  # trimestrielle : pas en novembre ; simplifié et franchise : rien
    assert l["111111111"]["date_limite"] == "2026-11-23"  # le 21 tombe un samedi : jour ouvré suivant
    assert l["111111111"]["libelle"] == "CA3 octobre 2026" and l["111111111"]["depot"] is None and l["111111111"]["source"] == "comptazap"
    assert l["222222222"]["date_limite"] == "2026-11-24"  # base 24 (le 26/10 était un report de week-end)
    d = l["222222222"]["depot"]
    assert (d["le"], d["montant"], d["source"], l["222222222"]["statut"]) == ("2026-11-09", 450, "comptazap", "declare")
    assert set(lignes(alice, "2026-10")) >= {"333333333"}  # octobre : le trimestre juillet – septembre
    assert lignes(alice, "2026-10")["333333333"]["libelle"] == "CA3 juillet – septembre 2026"
    assert lignes(alice, "2026-12")["444444444"]["type"] == "ACOMPTE"
    assert lignes(alice, "2027-05")["444444444"]["type"] == "CA12"  # CA12 en mai sans historique
    sans = {x["siren"] for x in alice.get("/api/tva?mois=2026-11").json()["sans"]}
    assert {"333333333", "444444444", "555555555"} <= sans
    # Régime forcé : la franchise est déclarée chaque mois
    assert alice.post("/api/tva/suivi", headers=H, json={"siren": "555555555", "champ": "regime", "valeur": "CA3"}).status_code == 200
    assert lignes(alice)["555555555"]["force"] == "CA3"


def test_suivi_a_deux_sans_ecrasement(app):
    alice, karim = app["connecte"]("alice"), app["connecte"]("karim")
    comptazap(app["dossier"], [{"siren": "111111111", "nom": "SARL B3", "regime": "Minirèel"}],
              [ca3("111111111", "2026-09", "21/10/2026", "07/10/2026 10:00:00")])
    m = {"siren": "111111111", "mois": "2026-11"}
    # Karim priorise et attribue le dossier à Alice ; Alice change le statut : aucun n'efface l'autre
    assert karim.post("/api/tva/suivi", headers=H, json={**m, "champ": "priorite", "valeur": "urgent"}).status_code == 200
    assert karim.post("/api/tva/suivi", headers=H, json={"siren": "111111111", "champ": "qui", "valeur": "alice"}).status_code == 200
    assert alice.post("/api/tva/suivi", headers=H, json={**m, "champ": "statut", "valeur": "attente_pieces"}).status_code == 200
    l = lignes(alice)["111111111"]
    assert (l["priorite"], l["qui"], l["statut"]) == ("urgent", "alice", "attente_pieces")
    # Remarque générale : Alice écrit ; Karim, qui avait l'ancienne version sous les yeux, est arrêté (409) au lieu d'écraser
    r = alice.post("/api/tva/suivi", headers=H, json={"siren": "111111111", "champ": "remarque", "valeur": "Banque pro manquante", "avant": ""})
    assert r.status_code == 200
    r = karim.post("/api/tva/suivi", headers=H, json={"siren": "111111111", "champ": "remarque", "valeur": "ok", "avant": ""})
    assert r.status_code == 409 and r.json()["actuel"]["texte"] == "Banque pro manquante"
    assert karim.post("/api/tva/suivi", headers=H, json={"siren": "111111111", "champ": "remarque", "valeur": "Relevé reçu",
                                                         "avant": "Banque pro manquante"}).status_code == 200
    assert lignes(alice)["111111111"]["remarque_dossier"]["par"] == "Karim Benali"
    # Journal : qui a changé quoi, le plus récent d'abord
    j = alice.get("/api/tva/dossier?siren=111111111").json()["journal"]
    assert [x["champ"] for x in j] == ["remarque", "remarque", "statut", "qui", "priorite"] and j[-1]["par"] == "Karim Benali"
    # Champs et valeurs contrôlés ; POST sans en-tête X-Suivi refusé
    assert alice.post("/api/tva/suivi", headers=H, json={**m, "champ": "depot_fictif", "valeur": "x"}).status_code == 422
    assert alice.post("/api/tva/suivi", headers=H, json={**m, "champ": "qui", "valeur": "inconnu"}).json()["valeur"] == ""
    assert alice.post("/api/tva/suivi", json={**m, "champ": "statut", "valeur": "pret"}).status_code == 403


def test_declare_en_attente(app):
    """« Déclaré, en attente » : plus d'alerte de retard ni d'urgence, mais pas compté comme déclaré ; le dépôt vu l'emporte."""
    alice = app["connecte"]("alice")
    o = [{"siren": "111111111", "nom": "SARL UN", "regime": "Minirèel"}]
    passe = ca3("111111111", "2026-01", "24/02/2026", "10/02/2026 10:00:00")
    comptazap(app["dossier"], o, [passe])
    m = {"siren": "111111111", "mois": "2026-03"}
    assert lignes(alice, "2026-03")["111111111"]["alerte"] == "retard"
    for champ, valeur in (("priorite", "urgent"), ("statut", "depose")):
        assert alice.post("/api/tva/suivi", headers=H, json={**m, "champ": champ, "valeur": valeur}).status_code == 200
    d = alice.get("/api/tva?mois=2026-03").json()
    l, c = d["lignes"][0], d["chiffres"]
    assert (l["statut"], l["depose"], l["fait"], l["alerte"]) == ("depose", True, False, None)
    assert (c["deposees"], c["declarees"], c["retard"], c["urgentes"]) == (1, 0, 0, 0)
    comptazap(app["dossier"], o, [passe, ca3("111111111", "2026-02", "24/03/2026", "12/03/2026 10:00:00")])
    l = lignes(alice, "2026-03")["111111111"]
    assert (l["statut"], l["depose"], l["fait"]) == ("declare", False, True)


def test_import_incomplet_refuse(app):
    """Un import qui perd plus de la moitié des dossiers ne remplace rien, sauf confirmation."""
    alice = app["connecte"]("alice")
    tous = [{"siren": f"{n:09d}", "nom": f"SAS {n}", "regime": "Réel normal"} for n in range(1, 13)]
    envoyer = lambda n, **plus: alice.post("/api/tva/import", headers=H, json={"obligations": tous[:n], "declarations": [], **plus})
    assert envoyer(12).status_code == 200
    r = envoyer(5)
    assert r.status_code == 409 and r.json()["action"] == "confirmer_import" and len(lignes(alice)) == 12
    assert envoyer(6).status_code == 200
    assert envoyer(12).status_code == 200 and envoyer(5, confirme=True).status_code == 200 and len(lignes(alice)) == 5


def test_import_comptazap_par_le_navigateur(app):
    """Import tel que l'envoie la page (bases ComptaZap lues dans le navigateur) : rangé par personne, fusionné à l'affichage,
    corrections faites dans ComptaZap reprises (régime forcé, rappel écarté)."""
    alice, karim = app["connecte"]("alice"), app["connecte"]("karim")
    d = {"obligations": [{"siren": "111111111", "nom": "SARL UN", "rof": "TVA1", "regime": "Minirèel"},
                         {"siren": "555555555", "nom": "EI FRANCHISE", "rof": "TVA1", "regime": "Franchise en base"},
                         {"siren": "666666666", "nom": "SAS RAPPEL ECARTE", "rof": "TVA1", "regime": "Réel normal"}],
         "declarations": [ca3("111111111", "2026-10", "24/11/2026", "12/11/2026 10:00:00", montant=900)],
         "paiements": [{"siren": "111111111", "dette_reference": "TVA 09/2026", "dette_date_limite": "24/10/2026", "solde": 310}],
         "forces": [{"siren": "555555555", "regime": "Minirèel"}], "ignores": [{"siren": "666666666", "periode": "10/2026"}],
         "maj_comptazap": "2026-11-16"}
    assert karim.post("/api/tva/import", json=d).status_code == 403  # sans en-tête X-Suivi
    r = karim.post("/api/tva/import", headers=H, json=d).json()
    assert (r["dossiers"], r["declarations"], r["forces"], r["ignores"]) == (3, 1, 1, 1)
    l = lignes(alice)  # Alice voit l'import de Karim
    assert l["111111111"]["depot"]["montant"] == 900 and l["111111111"]["depot"]["le"] == "2026-11-12"
    assert "555555555" in l  # régime forcé dans ComptaZap : la franchise devient à déclarer
    assert "666666666" not in l  # rappel écarté dans ComptaZap
    assert alice.get("/api/tva/dossier?siren=111111111").json()["dus"][0]["solde"] == 310
    assert karim.post("/api/tva/import", headers=H, json={"obligations": [], "declarations": []}).status_code == 422
    # Deux postes : chacun son fichier, rien n'est écrasé
    assert alice.post("/api/tva/import", headers=H, json={"obligations": [{"siren": "777777777", "nom": "SAS ALICE", "regime": "Réel normal"}],
                                                          "declarations": []}).status_code == 200
    assert {"111111111", "777777777"} <= set(lignes(alice))
    assert {s["personne"] for s in alice.get("/api/tva").json()["sources"]} == {"alice", "karim"}


def test_statuts_et_qui(app):
    """Étapes du dossier (À faire → À réviser → Attente de pièces → Prêt à déclarer) ; personne par défaut, remplaçable pour un
    mois ; « Déclaré » ne se choisit pas : seul le dépôt vu dans les déclarations importées déclare un dossier de ComptaZap."""
    alice = app["connecte"]("alice")
    comptazap(app["dossier"], [{"siren": "111111111", "nom": "SARL UN", "regime": "Minirèel"}], [ca3("111111111", "2026-09", "21/10/2026", "07/10/2026 10:00:00")])
    d = alice.get("/api/tva?mois=2026-11").json()
    assert list(d["statuts"]) == ["a_faire", "a_reviser", "attente_pieces", "pret", "depose"] and d["personnes"] == {"alice": "Alice Martin", "karim": "Karim Benali"}
    l = {x["siren"]: x for x in d["lignes"]}["111111111"]
    assert (l["qui"], l["statut"], l["fait"], l["manuel"]) == ("", "a_faire", False, False)
    assert alice.post("/api/tva/suivi", headers=H, json={"siren": "111111111", "champ": "qui", "valeur": "karim"}).status_code == 200
    assert lignes(alice)["111111111"]["qui"] == "karim"
    assert alice.post("/api/tva/suivi", headers=H, json={"siren": "111111111", "mois": "2026-11", "champ": "qui", "valeur": "alice"}).status_code == 200
    assert (lignes(alice)["111111111"]["qui"], lignes(alice, "2026-12")["111111111"]["qui"]) == ("alice", "karim")
    for s in ("a_reviser", "attente_pieces", "pret", "declare"):
        assert alice.post("/api/tva/suivi", headers=H, json={"siren": "111111111", "mois": "2026-11", "champ": "statut", "valeur": s}).status_code == 200
    l = lignes(alice)["111111111"]
    assert (l["statut"], l["fait"]) == ("a_faire", False)  # « declare » n'existe pas : retombe sur À faire
    r = alice.post("/api/tva/suivi", headers=H, json={"siren": "111111111", "mois": "2026-11", "champ": "depose", "valeur": {"type": "CA3", "le": "2026-11-10"}})
    assert r.status_code == 409  # dossier de ComptaZap : « Déclarée » ne se coche jamais à la main
    c = alice.get("/api/tva?mois=2026-11").json()["chiffres"]
    assert (c["declarees"], c["par_personne"]) == (0, [{"id": "alice", "nom": "Alice Martin", "total": 1, "declarees": 0}])


def test_notes_du_mois_une_par_personne(app):
    """Notes du mois : une plage par personne ; Alice et Karim écrivent en même temps sans jamais s'écraser."""
    alice, karim = app["connecte"]("alice"), app["connecte"]("karim")
    comptazap(app["dossier"], [{"siren": "111111111", "nom": "SARL UN", "regime": "Minirèel"}], [ca3("111111111", "2026-09", "21/10/2026", "07/10/2026 10:00:00")])
    m = {"siren": "111111111", "mois": "2026-11", "champ": "note"}
    assert alice.post("/api/tva/suivi", headers=H, json={**m, "valeur": "Relevé bancaire manquant"}).status_code == 200
    assert karim.post("/api/tva/suivi", headers=H, json={**m, "valeur": "Client relancé"}).status_code == 200
    n = lignes(alice)["111111111"]["notes"]
    assert (n["alice"]["texte"], n["karim"]["texte"], n["karim"]["par"]) == ("Relevé bancaire manquant", "Client relancé", "Karim Benali")
    assert alice.post("/api/tva/suivi", headers=H, json={**m, "valeur": ""}).status_code == 200  # note vidée : n'apparaît plus
    assert set(lignes(alice)["111111111"]["notes"]) == {"karim"}
    assert alice.get("/api/tva/dossier?siren=111111111").json()["journal"][0]["champ"] == "note"
    assert alice.post("/api/tva/suivi", headers=H, json={"siren": "111111111", "champ": "note", "valeur": "x"}).status_code == 422  # pas sans mois


def test_ecran_vide_sans_aucune_source(app):
    """Installation neuve, ni ComptaZap ni fichier : l'écran répond (vide), les sources disent « rien »."""
    alice = app["connecte"]("alice")
    d = alice.get("/api/tva").json()
    assert (d["lignes"], d["sans"], d["sources"]) == ([], [], [])
    s = alice.get("/api/sources").json()
    assert (s["comptazap"]["dossiers"], s["manuel"]["dossiers"], s["demo"]) == (0, 0, False)
    assert alice.get("/api/tva/dossier?siren=123456789").status_code == 404
