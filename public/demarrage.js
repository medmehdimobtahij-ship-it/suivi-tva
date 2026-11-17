/* Suivi TVA · démarrage : session, coque, page ; retour de la page Microsoft (liaison du compte). Chargé en dernier. */
"use strict";

async function demarrer() {
  if (!PAGES.some((p) => p[0] === S.page)) S.page = "tva";
  construireCoque();
  majRail();
  rendre();
  if (RETOUR_CONNEXION) {  // liaison du compte Microsoft (Paramètres › Sécurité)
    const r = RETOUR_CONNEXION;
    RETOUR_CONNEXION = null;
    if (r === "lie") toast("Compte Microsoft lié.");
    else toast(MESSAGES_MICROSOFT[r] || MESSAGES_MICROSOFT.erreur, { erreur: true, duree: 9000 });
    S.ongletParametres = "securite";
    aller("parametres");
  }
}

(async () => {
  try { S.moi = await api("GET", "/api/moi"); } catch (e) { if (e.message !== "401") pageConnexion(); return; }
  await demarrer();
})();
