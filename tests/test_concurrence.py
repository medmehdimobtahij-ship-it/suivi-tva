"""Deux personnes en même temps sur les mêmes dossiers : chaque modification ne touche que son champ (sous verrou), rien ne se
perd ; une remarque changée entre-temps n'est jamais écrasée (409) ; le journal garde chaque modification."""
import threading

from commun import H, ca3, comptazap, lignes


def test_modifications_simultanees_sans_perte(app):
    alice, karim = app["connecte"]("alice"), app["connecte"]("karim")
    sirens = [f"{i}{i}{i}{i}{i}{i}{i}{i}{i}" for i in range(1, 7)]
    comptazap(app["dossier"], [{"siren": s, "nom": f"SAS {s[0]}", "regime": "Réel normal"} for s in sirens],
              [ca3(s, "2026-09", "21/10/2026", "07/10/2026 10:00:00") for s in sirens])
    erreurs = []

    def travailler(c, actions):
        for siren, champ, valeur in actions:
            r = c.post("/api/tva/suivi", headers=H, json={"siren": siren, "mois": "2026-11", "champ": champ, "valeur": valeur})
            if r.status_code != 200:
                erreurs.append(r.text)

    # Alice pose les statuts et sa note, Karim les priorités, la personne et sa note : sur les mêmes dossiers, au même moment
    a = threading.Thread(target=travailler, args=(alice, [(s, c, v) for s in sirens for c, v in (("statut", "a_reviser"), ("note", f"Alice {s}"))]))
    k = threading.Thread(target=travailler, args=(karim, [(s, c, v) for s in sirens for c, v in (("priorite", "urgent"), ("qui", "karim"), ("note", f"Karim {s}"))]))
    a.start(); k.start(); a.join(); k.join()
    assert erreurs == []
    l = lignes(alice)
    for s in sirens:
        x = l[s]
        assert (x["statut"], x["priorite"], x["qui"]) == ("a_reviser", "urgent", "karim"), s
        assert (x["notes"]["alice"]["texte"], x["notes"]["karim"]["texte"]) == (f"Alice {s}", f"Karim {s}")
        assert len(alice.get(f"/api/tva/dossier?siren={s}").json()["journal"]) == 5


def test_remarque_jamais_ecrasee(app):
    """Remarque générale : chacun envoie le texte qu'il avait sous les yeux ; un seul des deux passe, l'autre reçoit le texte
    actuel (409) et relit avant de réécrire."""
    alice, karim = app["connecte"]("alice"), app["connecte"]("karim")
    comptazap(app["dossier"], [{"siren": "111111111", "nom": "SAS UN", "regime": "Réel normal"}], [])
    resultats = {}

    def ecrire(nom, c):
        resultats[nom] = c.post("/api/tva/suivi", headers=H, json={"siren": "111111111", "champ": "remarque", "valeur": f"Texte de {nom}", "avant": ""})

    t = [threading.Thread(target=ecrire, args=x) for x in (("alice", alice), ("karim", karim))]
    [x.start() for x in t]
    [x.join() for x in t]
    codes = sorted(r.status_code for r in resultats.values())
    assert codes == [200, 409]
    gagnant = next(n for n, r in resultats.items() if r.status_code == 200)
    perdant = next(r for r in resultats.values() if r.status_code == 409)
    assert perdant.json()["actuel"]["texte"] == f"Texte de {gagnant}"
    assert alice.get("/api/tva/dossier?siren=111111111").json()["suivi"]["remarque"]["texte"] == f"Texte de {gagnant}"
