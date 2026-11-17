"""Règles fiscales, fonction par fonction (tests/appel.php) : jours fériés et jour ouvré, régime, jour limite habituel,
périodicité déduite des dépôts, acomptes 3514, CA12, dossier créé en cours de route, dépôt en retard ou rectifié."""
from commun import appel, ca3


def acompte(limite, depot):
    return {"siren": "111111111", "numero_formulaire": "3514", "periode_debut": "", "periode_fin": "", "date_limite_depot": limite,
            "date_depot": depot, "type_depot": "Déclaration initiale", "montant": 500, "is_credit": False, "mode_transmission": "EDI"}


def ca12(limite, depot, debut="01/01/2025", fin="31/12/2025"):
    return {**acompte(limite, depot), "numero_formulaire": "3517SCA12", "periode_debut": debut, "periode_fin": fin}


def test_jours_feries_et_jour_ouvre():
    f = appel("tva_feries", 2026)
    # Pâques 2026 : 5 avril -> lundi de Pâques 6 avril, Ascension 14 mai, lundi de Pentecôte 25 mai
    assert {"2026-04-06", "2026-05-14", "2026-05-25", "2026-11-11", "2026-07-14"} <= set(f)
    assert appel("tva_ouvre", "2026-11-21") == "2026-11-23"   # samedi -> lundi
    assert appel("tva_ouvre", "2026-11-11") == "2026-11-12"   # 11 novembre -> lendemain
    assert appel("tva_ouvre", "2027-03-29") == "2027-03-30"   # lundi de Pâques 2027
    assert appel("tva_ouvre", "2026-11-24") == "2026-11-24"
    assert appel("tva_jour_du_mois", "2026-02", 31) == "2026-03-02"  # 31 février -> 28 (samedi) -> lundi 2 mars


def test_regime_de_la_source_puis_des_depots():
    assert appel("tva_regime", [], "Mini-réel") == "CA3"
    assert appel("tva_regime", [], "Réel normal") == "CA3"
    assert appel("tva_regime", [], "Réel simplifié d'imposition") == "RSI"
    assert appel("tva_regime", [], "Franchise en base") == ""
    assert appel("tva_regime", [], "Non assujetti") == ""
    # Régime inconnu : les formulaires déposés le disent
    assert appel("tva_regime", [ca3("1", "2026-09", "21/10/2026")], "") == "CA3"
    assert appel("tva_regime", [acompte("15/07/2026", "10/07/2026")], "") == "RSI"
    assert appel("tva_regime", [], "") == ""


def test_jour_habituel_le_plus_frequent():
    decl = [ca3("1", "2026-09", "19/10/2026"), ca3("1", "2026-08", "19/09/2026"), ca3("1", "2026-07", "21/08/2026"),
            ca3("1", "2026-06", "27/08/2026")]  # limite hors du mois suivant (report exceptionnel) : ignorée
    assert appel("tva_jour_habituel", decl, "CA3", "2026-11") == 19
    assert appel("tva_jour_habituel", [ca3("1", "2026-09", "19/10/2026"), ca3("1", "2026-08", "21/09/2026")], "CA3", "2026-11") == 19  # égalité : le plus petit
    assert appel("tva_jour_habituel", decl, "CA3", "2029-11") is None  # plus de deux ans avant l'échéance : oublié
    assert appel("tva_jour_habituel", [], "CA3", "2026-11") is None


def test_mensuelle_trimestrielle_et_jour():
    mens = [ca3("1", "2026-09", "19/10/2026", "15/10/2026"), ca3("1", "2026-08", "19/09/2026", "12/09/2026")]
    e = appel("tva_attendues", "1", mens, "Réel normal", "2026-11", None)
    assert [(x["type"], x["libelle"], x["date_limite"], x["periode_debut"], x["periode_fin"]) for x in e] == [
        ("CA3", "CA3 octobre 2026", "2026-11-19", "2026-10-01", "2026-10-31")]
    trim = [ca3("1", "2026-09", "24/10/2026", "20/10/2026", debut="01/07/2026")]
    assert appel("tva_attendues", "1", trim, "Réel normal", "2026-11", None) == []           # pas un mois de trimestre
    e = appel("tva_attendues", "1", trim, "Réel normal", "2027-01", None)
    assert [(x["libelle"], x["trimestre"], x["date_limite"]) for x in e] == [("CA3 octobre – décembre 2026", True, "2027-01-25")]  # 24/01/2027 = dimanche
    # Régime retenu à la main : trimestriel même avec des dépôts mensuels, ou plus rien à déclarer
    assert appel("tva_attendues", "1", mens, "Réel normal", "2026-11", None, "CA3T") == []
    assert appel("tva_attendues", "1", mens, "Réel normal", "2026-11", None, "aucun") == []
    # Sans dépôt passé : le jour saisi, sinon le 24
    assert appel("tva_attendues", "1", [], "", "2026-11", None, "CA3", 16)[0]["date_limite"] == "2026-11-16"
    assert appel("tva_attendues", "1", [], "", "2026-11", None, "CA3")[0]["date_limite"] == "2026-11-24"
    assert appel("tva_attendues", "1", mens, "", "2026-11", None, "CA3", 16)[0]["date_limite"] == "2026-11-19"  # les dépôts passés priment


def test_reel_simplifie_acomptes_et_ca12():
    decl = [acompte("15/07/2026", "10/07/2026"), acompte("15/12/2025", "12/12/2025"), ca12("05/05/2026", "28/04/2026")]
    juillet = appel("tva_attendues", "1", decl, "Réel simplifié", "2027-07", None)
    assert [(x["type"], x["libelle"], x["date_limite"]) for x in juillet] == [("ACOMPTE", "Acompte de juillet (3514)", "2027-07-15")]
    assert [x["type"] for x in appel("tva_attendues", "1", decl, "Réel simplifié", "2026-12", None)] == ["ACOMPTE"]
    mai = appel("tva_attendues", "1", decl, "Réel simplifié", "2027-05", None)
    assert [(x["type"], x["date_limite"]) for x in mai] == [("CA12", "2027-05-05")]
    assert appel("tva_attendues", "1", decl, "Réel simplifié", "2026-11", None) == []
    # Exercice clos au 30 juin : CA12 en septembre (mois des dépôts passés), plus en mai
    decale = [ca12("03/10/2025", "01/10/2025", "01/07/2024", "30/06/2025")]
    assert [x["type"] for x in appel("tva_attendues", "1", decale, "Réel simplifié", "2026-10", None)] == ["CA12"]
    assert appel("tva_attendues", "1", decale, "Réel simplifié", "2026-05", None) == []


def test_dossier_cree_apres_la_periode():
    assert appel("tva_attendues", "1", [], "Réel normal", "2026-11", "2026-11-03") == []      # créé en novembre : rien pour octobre
    assert len(appel("tva_attendues", "1", [], "Réel normal", "2026-11", "2026-10-15")) == 1


def test_depot_en_retard_et_rectificative():
    e = appel("tva_attendues", "1", [ca3("1", "2026-09", "19/10/2026", "15/10/2026")], "Réel normal", "2026-11", None)[0]
    retard = [ca3("1", "2026-10", "19/11/2026", "20/11/2026 09:30:00", montant=640),
              {**ca3("1", "2026-10", "19/11/2026", "25/11/2026 10:00:00", montant=700), "type_depot": "Déclaration rectificative"}]
    d = appel("tva_depot", e, retard, "2026-11")
    assert (d["le"], d["heure"], d["montant"], d["en_retard"], d["rectificative"]) == ("2026-11-20", "09:30", 640, True, True)
    assert appel("tva_depot", e, [ca3("1", "2026-09", "19/10/2026", "15/10/2026")], "2026-11") is None
    # Acompte : retrouvé par sa date limite dans le mois
    a = appel("tva_attendues", "1", [acompte("15/12/2025", "12/12/2025")], "Réel simplifié", "2026-12", None)[0]
    assert appel("tva_depot", a, [acompte("15/12/2026", "11/12/2026")], "2026-12")["le"] == "2026-12-11"


def test_lecture_des_fichiers():
    """Valeurs d'un fichier CSV : régimes écrits librement, dates et montants à la française."""
    assert [appel("pf_regime", t) for t in ["CA3", "mensuelle", "Réel normal", "CA3 trimestrielle", "RSI", "réel simplifié", "CA12",
                                            "Franchise en base", "non assujetti", "??"]] == ["CA3", "CA3", "CA3", "CA3T", "RSI", "RSI", "RSI", "aucun", "aucun", None]
    assert [appel("pf_date", t) for t in ["5/3/2026", "05/03/26", "2026-03-05", "31/02/2026", "mars"]] == ["05/03/2026", "05/03/2026", "05/03/2026", None, None]
    assert [appel("pf_montant", t) for t in ["1 234,56", "1.234,56", "-310", "1234.5 €", ""]] == [1234.56, 1234.56, -310, 1234.5, None]
