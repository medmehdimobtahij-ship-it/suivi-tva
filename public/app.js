/* Suivi TVA · l'interface (sans bibliothèque), design « Porcelaine » : sol gris froid, cartes blanches, l'encre noire pour agir.
   Ce fichier : outils communs, coque (en-tête), connexion et Paramètres (sources, sécurité). L'écran du suivi : tva.js ;
   demarrage.js lance le tout. Données et règles : côté serveur (src/). */
"use strict";

// ---------- Outils ----------
const ICONES = {
  retour: '<path d="M15 6l-6 6 6 6"/>',
  // Tracés Lucide (lucide.dev, licence ISC)
  tva: '<path d="M19 5 5 19"/><circle cx="6.5" cy="6.5" r="2.5"/><circle cx="17.5" cy="17.5" r="2.5"/>',
  parametres: '<path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"/><circle cx="12" cy="12" r="3"/>',
  lune: '<path d="M19.5 14.6A7.6 7.6 0 0 1 9.4 4.5a7.6 7.6 0 1 0 10.1 10.1z"/>',
  soleil: '<circle cx="12" cy="12" r="3.8"/><path d="M12 2.8v2M12 19.2v2M2.8 12h2M19.2 12h2M5.5 5.5l1.4 1.4M17.1 17.1l1.4 1.4M5.5 18.5l1.4-1.4M17.1 6.9l1.4-1.4"/>',
  recherche: '<circle cx="10.8" cy="10.8" r="6.3"/><path d="M15.5 15.5l4.5 4.5"/>',
  plus: '<path d="M12 5v14M5 12h14"/>',
  ouvrir: '<path d="M8 16 16 8M9.5 8H16v6.5"/>',
  mail: '<rect x="3.5" y="5.5" width="17" height="13" rx="2.5"/><path d="m4.5 7.5 7.5 5.5 7.5-5.5"/>',
  chevron: '<path d="m10 7 5 5-5 5"/>',
  bas: '<path d="m7 10 5 5 5-5"/>',
  actualiser: '<path d="M21 12a9 9 0 1 1-9-9c2.52 0 4.93 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/>',
  telecharger: '<path d="M12 15V3"/><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5"/>',
  importer: '<path d="M12 3v12"/><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m17 8-5-5-5 5"/>',
  copier: '<rect x="8" y="8" width="13" height="13" rx="2.5"/><path d="M16 8V5.5A2.5 2.5 0 0 0 13.5 3h-8A2.5 2.5 0 0 0 3 5.5v8A2.5 2.5 0 0 0 5.5 16H8"/>',
  fermer: '<path d="M6 6l12 12M18 6 6 18"/>',
  note: '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/><path d="M8 8h8M8 12h5"/>',
  pdf: '<path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/><path d="M8 13h8M8 17h5"/>',
  coche: '<path d="m5 12.5 4.5 4.5L19 7.5"/>',
  dossier: '<path d="M3.5 7.5a2 2 0 0 1 2-2h3.7l2 2h7.3a2 2 0 0 1 2 2v7.5a2 2 0 0 1-2 2h-13a2 2 0 0 1-2-2z"/>',
  bouclier: '<path d="M12 21.5s7.5-3.6 7.5-9.5V5.6L12 2.8 4.5 5.6V12c0 5.9 7.5 9.5 7.5 9.5z"/>',
  bouclierOk: '<path d="M12 21.5s7.5-3.6 7.5-9.5V5.6L12 2.8 4.5 5.6V12c0 5.9 7.5 9.5 7.5 9.5z"/><path d="m8.8 11.9 2.2 2.2 4.3-4.4"/>',
};
const icone = (nom, cls = "") => `<svg class="ic ${cls}" viewBox="0 0 24 24" aria-hidden="true">${ICONES[nom]}</svg>`;

function el(html) { const t = document.createElement("template"); t.innerHTML = html.trim(); return t.content.firstElementChild; }
const echap = (s) => String(s ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
const $ = (sel, racine = document) => racine.querySelector(sel);
const $$ = (sel, racine = document) => [...racine.querySelectorAll(sel)];
const attendre = (ms) => new Promise((r) => setTimeout(r, ms));
const MOUVEMENT = !matchMedia("(prefers-reduced-motion: reduce)").matches;
const pluriel = (n, mot, motPluriel = mot + "s") => `${n} ${n > 1 ? motPluriel : mot}`;

/** Montants en centimes (comme le serveur) : 76600 -> « 766 € », 7660 -> « 76,60 € ». */
function euros(centimes) {
  const v = (centimes || 0) / 100;
  return v.toLocaleString("fr-FR", { minimumFractionDigits: Number.isInteger(v) ? 0 : 2, maximumFractionDigits: 2 }).replace(/\u202f/g, "\u00a0") + "\u00a0€";
}
/** « 2026-12-15 » ou « 15/12/2026 » -> « 15/12 » ; avec annee : « 15/12/2026 ». */
function dateFr(texte, annee = false) {
  if (!texte) return "";
  const m = String(texte).match(/^(\d{4})-(\d{2})-(\d{2})/);
  const [j, mo, a] = m ? [m[3], m[2], m[1]] : String(texte).slice(0, 10).split("/");
  return annee && a ? `${j}/${mo}/${a}` : `${j}/${mo}`;
}
const heureFr = (iso) => (iso && iso.length > 11 ? iso.slice(11, 16) : "");
/** « 2026-11-03 14:20 » -> « 03/11 à 14:20 ». */
const quandFr = (iso) => (iso ? `${dateFr(iso)}${heureFr(iso) ? ` à ${heureFr(iso)}` : ""}` : "");

function initiales(nom) {
  const mots = (nom || "").replace(/-/g, " ").split(/\s+/).filter((m) => /[\p{L}\p{N}]/u.test(m[0] || ""));
  if (!mots.length) return "?";
  return (mots[0][0] + (mots[1] ? mots[1][0] : mots[0].slice(1, 2))).toUpperCase();
}
const TEINTES = [["#ECEBFF", "#4F4BD9"], ["#E2F2E9", "#1C7347"], ["#FCEFD9", "#9A5B00"], ["#E4EEFA", "#22599B"], ["#F8E6EE", "#A23462"], ["#EEF0F2", "#3A3D43"]];
const TEINTES_SOMBRE = [["#2A2850", "#B3B1FF"], ["#15302A", "#5CCB96"], ["#3A2A14", "#F2B154"], ["#16283F", "#8CB8EC"], ["#3A1D2B", "#F08DB6"], ["#2A2C31", "#C9CCD2"]];
function teinte(nom) {
  let h = 0; for (const c of (nom || "").toLowerCase()) h = (h * 31 + c.codePointAt(0)) >>> 0;
  return (S.theme === "sombre" ? TEINTES_SOMBRE : TEINTES)[h % TEINTES.length];
}
function avatar(nom, cls = "", balise = "span") {
  const [fond, encre] = teinte(nom);
  return `<${balise} class="avatar ${cls}" style="background:${fond};color:${encre}" title="${echap(nom)}">${echap(initiales(nom))}</${balise}>`;
}

async function copierTexte(texte, message = "Copié dans le presse-papiers.") {
  try { await navigator.clipboard.writeText(texte); toast(message); }
  catch {  // navigateur sans accès au presse-papiers : copie à l'ancienne
    const z = el("<textarea></textarea>"); z.value = texte; document.body.append(z); z.select();
    document.execCommand("copy"); z.remove(); toast(message);
  }
}
/** Après la frappe : f n'est appelée qu'une fois la saisie terminée (ms sans nouvelle touche). */
function apresFrappe(f, ms = 250) { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => f(...a), ms); }; }

// ---------- Échanges avec le serveur ----------
let RELECTURE_AUTO = false;
/** Relectures automatiques (minuteurs) : le serveur ne les compte pas comme une activité (session fermée après 2 h sans rien faire). */
function relectureAuto(f) { RELECTURE_AUTO = true; try { return f(); } finally { RELECTURE_AUTO = false; } }
async function api(methode, url, corps) {
  let r;
  try {
    r = await fetch(url, { method: methode, credentials: "same-origin",
      headers: { "Content-Type": "application/json", "X-Suivi": "1", ...(RELECTURE_AUTO ? { "X-Suivi-Auto": "1" } : {}) },
      body: corps === undefined ? undefined : JSON.stringify(corps) });
  } catch { throw new Error("Connexion au serveur impossible : vérifiez que le Suivi TVA est lancé."); }  // serveur arrêté, réseau coupé
  if (r.status === 401 && url !== "/api/connexion") { pageConnexion(url === "/api/moi" ? "" : "Session expirée : reconnectez-vous."); throw new Error("401"); }
  const d = r.headers.get("content-type")?.includes("json") ? await r.json() : {};
  if (!r.ok) {
    const e = new Error(d.erreur || (d.champs ? Object.values(d.champs).join(" ") : "Erreur du serveur."));
    e.champs = d.champs; e.statut = r.status; e.action = d.action; e.connecter = d.connecter; throw e;
  }
  return d;
}

function toast(texte, options = {}) {
  const t = el(`<div class="toast ${options.erreur ? "erreur" : ""}"><span>${echap(texte)}</span></div>`);
  if (options.action) {
    const b = el(`<button>${echap(options.action)}</button>`); b.onclick = () => { options.auClic(); partir(); }; t.append(b);
  }
  $("#toasts").append(t);
  const partir = () => { t.classList.add("part"); setTimeout(() => t.remove(), 260); };
  setTimeout(partir, options.duree || 3600);
}
function signalerErreur(e) { if (e.message !== "401") toast(e.message, { erreur: true, duree: 6000 }); }

// ---------- État ----------
const S = {
  moi: null, page: "tva",  // on arrive toujours sur le suivi du mois
  ongletParametres: "sources",
  theme: (() => { try { return localStorage.getItem("suivi-tva-theme") || "clair"; } catch { return "clair"; } })(),
};
document.documentElement.dataset.theme = S.theme;

// ---------- Connexion : mot de passe, ou compte Microsoft du cabinet (si l'application Microsoft est réglée) ----------
const LOGO_MICROSOFT = `<svg class="logo-ms" viewBox="0 0 21 21" aria-hidden="true"><rect x="1" y="1" width="9" height="9" fill="#f25022"/>
  <rect x="11" y="1" width="9" height="9" fill="#7fba00"/><rect x="1" y="11" width="9" height="9" fill="#00a4ef"/><rect x="11" y="11" width="9" height="9" fill="#ffb900"/></svg>`;
const MESSAGES_MICROSOFT = {
  refuse: "Connexion annulée sur la page Microsoft.",
  inconnu: "Ce compte Microsoft n'est lié à aucun compte du Suivi TVA : connectez-vous une fois avec votre mot de passe, puis liez-le dans Paramètres.",
  mfa: "Double authentification exigée : validez la connexion dans Microsoft Authenticator. Si Microsoft ne vous la demande pas, un administrateur doit l'activer pour le cabinet (Microsoft Entra).",
  expire: "Connexion trop ancienne, ou commencée dans un autre navigateur : recommencez.",
  indisponible: "La connexion Microsoft n'est pas activée ici (réglage « microsoft_client_id », site en HTTPS).",
  personnel: "Utilisez votre compte Microsoft du cabinet, pas un compte personnel.",
  deja: "Ce compte Microsoft est déjà lié à un autre compte du Suivi TVA.",
  organisation: "Ce compte Microsoft n'appartient pas à l'organisation du cabinet.",
  consentement: "Un administrateur Microsoft du cabinet doit d'abord autoriser l'application (une seule fois).",
  erreur: "Microsoft n'a pas pu confirmer la connexion : réessayez.",
};
let RETOUR_CONNEXION = (() => {  // /?microsoft=… : résultat de la page Microsoft (connexion, liaison du compte), puis adresse nettoyée
  const q = new URLSearchParams(location.search);
  const r = q.get("microsoft");
  if (!r) return null;
  history.replaceState(null, "", "/");
  return r;
})();

function pageConnexion(message = "") {
  if (S.moi) S.moiAvant = S.moi;  // une autre personne qui se connecte : page rechargée (rien de la session d'avant ne reste)
  S.moi = null;
  clearInterval(S.minuteur); S.minuteur = null;  // relectures arrêtées : l'écran de connexion n'est plus redessiné
  const deja = $("#racine .connexion");
  if (deja) { if (message) $(".msg-erreur", deja).textContent = message; return; }  // déjà affichée : la saisie en cours reste
  $("#couche-modales").innerHTML = "";
  $("#racine").innerHTML = "";
  if (!message && RETOUR_CONNEXION) { message = MESSAGES_MICROSOFT[RETOUR_CONNEXION] || ""; RETOUR_CONNEXION = null; }  // affiché une fois
  const f = el(`<div class="connexion"><form autocomplete="on">
      <div class="logo"><img src="logo.svg" alt=""></div>
      <div><h1>Suivi TVA</h1><div class="sous-connexion"></div></div>
      <div class="bandeau-demo cache"><b>Mode démo</b> : données fictives. Identifiant <code>demo</code>, mot de passe <code>demo</code>.</div>
      <a class="btn principal btn-microsoft cache" href="/api/microsoft/connexion">${LOGO_MICROSOFT}Se connecter avec Microsoft</a>
      <div class="separateur-ou cache"><span>ou</span></div>
      <div class="par-mdp cache">
        <div class="champ"><label for="id">Identifiant</label><input id="id" class="saisie" name="username" autocomplete="username"></div>
        <div class="champ"><label for="mdp">Mot de passe</label><input id="mdp" class="saisie" type="password" name="password" autocomplete="current-password"></div>
        <button class="btn principal" type="submit">Se connecter</button>
      </div>
      <div class="msg-erreur">${echap(message)}</div>
      <div class="pied-connexion">Session fermée après 2 h sans activité</div>
    </form></div>`);
  $("#racine").append(f);
  $("form", f).onsubmit = async (ev) => {
    ev.preventDefault();
    try {
      const moi = await api("POST", "/api/connexion", { identifiant: $("#id", f).value, mot_de_passe: $("#mdp", f).value });
      if (S.moiAvant && S.moiAvant.identifiant !== moi.identifiant) return location.replace("/");
      S.moi = moi; await demarrer();
    } catch (e) { $(".msg-erreur", f).textContent = e.message; }
  };
  fetch("/api/connexion/options", { credentials: "same-origin" }).then((r) => r.json()).then((o) => {
    $(".btn-microsoft", f).classList.toggle("cache", !o.microsoft);
    $(".separateur-ou", f).classList.toggle("cache", !(o.microsoft && o.mot_de_passe));
    $(".par-mdp", f).classList.toggle("cache", !o.mot_de_passe);
    $(".sous-connexion", f).textContent = o.cabinet || "";
    if (o.demo) {  // démo : identifiants affichés et déjà remplis
      $(".bandeau-demo", f).classList.remove("cache");
      $("#id", f).value = "demo"; $("#mdp", f).value = "demo";
      $('button[type="submit"]', f).focus();
    } else if (o.microsoft) $(".btn-microsoft", f).focus(); else $("#id", f).focus();
  }).catch(() => { $(".par-mdp", f).classList.remove("cache"); });  // options illisibles : mot de passe seul
}

// ---------- Coque : en-tête, pages ----------
// [code, nom, icône, page]
const PAGES = [
  ["tva", "Suivi TVA", "tva", () => pageTva],
  ["parametres", "Paramètres", "parametres", () => pageParametres],
];
const page = (code) => PAGES.find((p) => p[0] === code) || PAGES[0];

/** Coque : en-tête avec bouton Retour (Paramètres), titre, chiffres clés de la page, thème et menu de la personne. */
function construireCoque() {
  $("#racine").innerHTML = "";
  const c = el(`<div id="coque" class="sans-rail">
    <main id="droite">
      <header class="entete">
        <button class="rond retour cache" id="retour" title="Retour au suivi">${icone("retour")}</button>
        <span class="logo logo-entete"><img src="logo.svg" alt=""></span>
        <div style="min-width:0"><h1 id="titre"></h1><div class="sous" id="sous"></div></div>
        <div class="outils">
          ${S.moi.demo ? '<span class="pastille p-orange" title="Données fictives, aucun appel vers l\'extérieur">Démo</span>' : ""}
          <button class="rond" id="params" title="Paramètres">${icone("parametres")}</button>
          <button class="rond bouton-theme" title="Changer de thème">${icone(S.theme === "sombre" ? "soleil" : "lune")}</button>
          ${avatar(S.moi.nom, "", "button").replace("<button", '<button id="moi"')}
        </div>
      </header>
      <section id="page"></section>
    </main>
  </div>`);
  $("#racine").append(c);
  // Retour : page précédente du site, jamais une page d'avant (sinon on quitterait l'application)
  $("#retour", c).onclick = () => (history.state?.interne ? history.back() : aller("tva"));
  $(".bouton-theme", c).onclick = basculerTheme;
  $("#params", c).onclick = () => aller("parametres");
  $("#moi", c).onclick = (ev) => {
    menu(ev.currentTarget, [
      [`Connecté : ${S.moi.nom}`, null],
      ["Paramètres", () => aller("parametres")],
      "-",
      ["Se déconnecter", async () => {
        try { await api("POST", "/api/deconnexion"); } catch (e) { if (e.message !== "401") return signalerErreur(e); }
        location.replace("/");  // page rechargée : rien de la personne précédente ne reste
      }],
    ]);
  };
  // Retour du navigateur (ou de la souris) : page précédente ; écouteur posé une seule fois (la coque est refaite à chaque connexion)
  if (!construireCoque.retour) {
    construireCoque.retour = true;
    addEventListener("popstate", (ev) => { if (ev.state?.page && S.moi) aller(ev.state.page, true, false); });
  }
  history.replaceState({ page: S.page }, "");
}

/** Bouton Retour (hors suivi) et bouton Paramètres. */
function majRail() {
  $("#retour").classList.toggle("cache", S.page === "tva");
  $(".logo-entete").classList.toggle("cache", S.page !== "tva");
  $("#params").classList.toggle("cache", S.page === "parametres");
}

function basculerTheme() {
  S.theme = S.theme === "sombre" ? "clair" : "sombre";
  try { localStorage.setItem("suivi-tva-theme", S.theme); } catch { /* navigateur privé : thème non retenu */ }
  document.documentElement.dataset.theme = S.theme;
  $(".bouton-theme").innerHTML = icone(S.theme === "sombre" ? "soleil" : "lune");
  const moi = $("#moi"), [fond, encre] = teinte(S.moi.nom);
  moi.style.background = fond; moi.style.color = encre;
}

async function aller(code, avecTransition = true, historique = true) {
  fermerMenus();
  // Fenêtres de la page quittée fermées (bouton Retour du navigateur), sauf un envoi en cours (fenêtre bloquée)
  const fenetres = $$("#couche-modales .voile:not(.part) .fenetre");
  if (!fenetres.some((f) => f.bloquee)) fenetres.forEach((f) => f.fermer?.());
  const change = code !== S.page;
  if (change && historique) history.pushState({ page: code, interne: true }, "");  // le bouton Retour du navigateur revient ici
  S.page = code;
  majRail();
  const zone = $("#page");
  if (change && avecTransition && MOUVEMENT) {
    zone.classList.remove("entree"); zone.classList.add("sortie");
    await attendre(140);
  }
  rendre();
  if (MOUVEMENT) { zone.classList.remove("sortie", "entree"); void zone.offsetWidth; zone.classList.add("entree"); }
}

function rendre() {
  const [, nom, , fabrique] = page(S.page);
  $("#titre").textContent = nom;
  entete("");
  const zone = $("#page");
  clearInterval(S.minuteur); S.minuteur = null;  // relectures périodiques de la page précédente arrêtées
  zone.innerHTML = "";
  zone.classList.remove("page-outil");  // le suivi se met en page-outil lui-même
  fabrique()(zone);
}
/** Sous le titre : les chiffres clés de la page (jamais de texte de remplissage). */
function entete(html) { $("#sous").innerHTML = html; }
const chiffre = (n, legende, couleur = "") => `<span class="chiffre ${couleur}"><b>${n}</b> ${echap(legende)}</span>`;

// ---------- Pilule glissante ----------
function segmentsReplacer(conteneur) {
  const b = $("button.actif", conteneur), pilule = $(".pilule", conteneur);
  if (b && pilule) { pilule.style.left = b.offsetLeft + "px"; pilule.style.width = b.offsetWidth + "px"; }
}
function segments(conteneur, valeur, auChoix) {
  const pilule = $(".pilule", conteneur);
  const placer = (b, anime) => {
    if (!anime) pilule.style.transition = "none";
    pilule.style.left = b.offsetLeft + "px"; pilule.style.width = b.offsetWidth + "px";
    if (!anime) { void pilule.offsetWidth; pilule.style.transition = ""; }
    $$("button", conteneur).forEach((x) => x.classList.toggle("actif", x === b));
  };
  const boutons = $$("button", conteneur);
  requestAnimationFrame(() => placer(boutons.find((b) => b.dataset.v === valeur) || boutons[0], false));
  boutons.forEach((b) => b.onclick = () => { placer(b, true); auChoix(b.dataset.v); });
  return { placer };
}

// ---------- Menus ----------
function fermerMenus() { $$(".menu-flottant").forEach((m) => m.remove()); }
/** items : [libellé, fonction] ; [libellé, null] = titre ; "-" = séparateur ; [libellé, fonction, { coche, inactif }]. */
function menu(ancre, items, position = null) {
  fermerMenus();
  const m = el(`<div class="menu-flottant" role="menu"></div>`);
  for (const it of items) {
    if (it === "-") { m.append(el("<hr>")); continue; }
    const [libelle, fn, o = {}] = it;
    if (!fn) { m.append(el(`<div class="titre-menu">${echap(libelle)}</div>`)); continue; }
    const b = el(`<button role="menuitem" ${o.inactif ? "disabled" : ""}>${"coche" in o ? `<span class="coche-menu">${o.coche ? icone("coche") : ""}</span>` : ""}${echap(libelle)}</button>`);
    b.onclick = () => { fermerMenus(); fn(); };
    m.append(b);
  }
  document.body.append(m);
  const r = position ? { left: position.x, right: position.x, top: position.y, bottom: position.y } : ancre.getBoundingClientRect(), mr = m.getBoundingClientRect();
  m.style.left = Math.max(10, Math.min(r.left, innerWidth - mr.width - 10)) + "px";
  m.style.top = Math.max(10, r.bottom + mr.height + 6 > innerHeight ? r.top - mr.height - 6 : r.bottom + 6) + "px";
  setTimeout(() => addEventListener("pointerdown", function dehors(e) {
    if (!m.contains(e.target)) { m.remove(); removeEventListener("pointerdown", dehors); }
  }), 0);
}
/** Petit choix (Vous / Tu, M. / Mme, règlement…) : bouton compact qui ouvre un menu coché. */
function choixMini(options, valeur, auChoix, { courts = null, titre = "", inactif = false } = {}) {
  const textes = courts || options;
  const b = el(`<button class="choix-mini ${valeur === "" ? "vide" : ""}" title="${echap(titre)}" ${inactif ? "disabled" : ""}>
    <span>${echap(textes[valeur] ?? valeur)}</span>${icone("bas")}</button>`);
  b.onclick = (ev) => {
    ev.stopPropagation();
    menu(b, Object.entries(options).map(([k, l]) => [l, () => {
      if (k === valeur) return;
      valeur = k; $("span", b).textContent = textes[k] ?? k; b.classList.toggle("vide", k === ""); auChoix(k);
    }, { coche: k === valeur }]));
  };
  return b;
}

// ---------- Fenêtres ----------
function fenetre({ titre, sous = "", corps = "", pied = "", classe = "" }) {
  const v = el(`<div class="voile"><div class="fenetre ${classe}" role="dialog" aria-modal="true">
      <div class="f-tete"><div style="min-width:0"><h2>${titre}</h2>${sous ? `<div class="sous">${sous}</div>` : ""}</div>
        <button class="rond fermer" title="Fermer (Échap)">${icone("fermer")}</button></div>
      <div class="f-corps">${corps}</div>${pied ? `<div class="f-pied">${pied}</div>` : ""}</div></div>`);
  const f = $(".fenetre", v);
  const fermer = () => {
    if (!v.isConnected || f.bloquee) return;
    removeEventListener("keydown", echap_);
    v.classList.add("part"); setTimeout(() => v.remove(), MOUVEMENT ? 180 : 0);
    f.aLaFermeture?.();
  };
  const echap_ = (e) => { if (e.key === "Escape" && $("#couche-modales").lastElementChild === v) fermer(); };
  addEventListener("keydown", echap_);
  $(".fermer", f).onclick = fermer;
  v.addEventListener("pointerdown", (e) => { if (e.target === v) v.dataset.dehors = "1"; });
  v.addEventListener("pointerup", (e) => { if (e.target === v && v.dataset.dehors) fermer(); delete v.dataset.dehors; });
  $("#couche-modales").append(v);
  f.fermer = fermer;
  setTimeout(() => $("input:not([type=checkbox]):not([type=radio]):not([type=file]), select, textarea", f)?.focus(), 60);
  return f;
}
/** Question oui / non dans une fenêtre du site (jamais la boîte grise du navigateur). */
function confirmer({ titre, texte = "", oui = "Oui", non = "Annuler", danger = false }) {
  return new Promise((ok) => {
    const f = fenetre({ titre, classe: "petite", corps: texte ? `<div>${texte}</div>` : "",
      pied: `<button class="btn" data-a="non">${echap(non)}</button><button class="btn principal ${danger ? "danger-plein" : ""}" data-a="oui">${echap(oui)}</button>` });
    let reponse = false;
    f.aLaFermeture = () => ok(reponse);
    $('[data-a="non"]', f).onclick = () => f.fermer();
    $('[data-a="oui"]', f).onclick = () => { reponse = true; f.fermer(); };
    setTimeout(() => $('[data-a="oui"]', f).focus(), 80);
  });
}
/** Saisie d'un texte (commentaire…) ; null si annulé. */
function demanderTexte({ titre, sous = "", libelle, valeur = "", indication = "", ok = "Enregistrer", long = true }) {
  return new Promise((rep) => {
    const f = fenetre({ titre, sous, classe: "petite",
      corps: champ("texte", libelle, long ? zoneTexte("texte", valeur, `placeholder="${echap(indication)}" style="min-height:120px"`)
        : saisie("texte", valeur, `placeholder="${echap(indication)}"`)),
      pied: `<button class="btn" data-a="non">Annuler</button><button class="btn principal" data-a="oui">${echap(ok)}</button>` });
    let r = null;
    f.aLaFermeture = () => rep(r);
    $('[data-a="non"]', f).onclick = () => f.fermer();
    $('[data-a="oui"]', f).onclick = () => { r = $('[name="texte"]', f).value.trim(); f.fermer(); };
  });
}

function erreursChamps(f, champs = {}) {
  $$(".msg-erreur[data-pour]", f).forEach((m) => m.remove());
  $$(".saisie.erreur", f).forEach((x) => x.classList.remove("erreur"));
  for (const [cle, msg] of Object.entries(champs)) {
    const c = $(`[name="${cle}"]`, f);
    if (c) { c.classList.add("erreur"); c.closest(".champ")?.append(el(`<div class="msg-erreur" data-pour="${cle}">${echap(msg)}</div>`)); }
    else toast(msg, { erreur: true });
  }
}

const champ = (nom, libelle, controle, aide = "") =>
  `<div class="champ"><label for="c-${nom}">${libelle}</label>${controle}${aide ? `<small class="aide">${aide}</small>` : ""}</div>`;
const saisie = (nom, valeur = "", attrs = "") => `<input id="c-${nom}" name="${nom}" class="saisie" value="${echap(valeur)}" ${attrs}>`;
const liste = (nom, options, valeur = "") => `<select id="c-${nom}" name="${nom}" class="saisie">${Object.entries(options)
  .map(([k, l]) => `<option value="${echap(k)}" ${String(k) === String(valeur) ? "selected" : ""}>${echap(l)}</option>`).join("")}</select>`;
const zoneTexte = (nom, valeur = "", attrs = "") => `<textarea id="c-${nom}" name="${nom}" class="saisie" ${attrs}>${echap(valeur)}</textarea>`;
const caseACocher = (nom, libelle, coche, attrs = "") => `<label class="case"><input type="checkbox" name="${nom}" ${coche ? "checked" : ""} ${attrs}>${libelle}</label>`;
const revele = (html, ouvert) => `<div class="revele ${ouvert ? "ouvert" : ""}" ${ouvert ? "" : "inert"}><div>${html}</div></div>`;
function ouvrirRevele(bloc, ouvert) { bloc.classList.toggle("ouvert", ouvert); bloc.toggleAttribute("inert", !ouvert); }
const valeurs = (f) => Object.fromEntries($$("[name]", f).map((x) => [x.name, x.type === "checkbox" ? x.checked : x.value]));

// ---------- Paramètres ----------
const ONGLETS_PARAMETRES = [["sources", "Sources et services"], ["securite", "Sécurité"]];
function pageParametres(zone) {
  const z = el(`<div class="page-scroll"><div class="parametres">
      <div class="segments" id="onglets-param"><span class="pilule"></span>${ONGLETS_PARAMETRES.map(([k, l]) => `<button data-v="${k}">${l}</button>`).join("")}</div>
      <div id="contenu-param" class="contenu-param"></div></div></div>`);
  zone.append(z);
  const afficher = (o) => {
    S.ongletParametres = o;
    const c = $("#contenu-param", z);
    c.innerHTML = '<div class="groupe"></div>';
    ({ sources: sectionSources, securite: sectionSecurite })[o]($(".groupe", c));
    if (MOUVEMENT) c.animate([{ opacity: 0, transform: "translateY(6px)" }, { opacity: 1, transform: "none" }], { duration: 220, easing: "cubic-bezier(.33,1,.68,1)" });
  };
  segments($("#onglets-param", z), S.ongletParametres, afficher);
  afficher(S.ongletParametres);
}

// ---------- Sources et services : tout est facultatif, chacun dit s'il est relié ou non ----------
async function sectionSources(bloc) {
  bloc.innerHTML = '<div class="aide">Chargement…</div>';
  let s;
  try { s = await api("GET", "/api/sources"); } catch (e) { bloc.innerHTML = `<div class="alerte">${echap(e.message)}</div>`; return; }
  const etat = (ok, texte) => `<span class="pastille ${ok === null ? "p-orange" : ok ? "p-vert" : ""}">${echap(texte)}</span>`;
  const demo = (ok, texte) => (s.demo ? etat(null, "Désactivé en démo") : etat(ok, texte));
  const cz = s.comptazap, man = s.manuel;
  const ligne = (titre, pastille, texte, boutons = "") => `<div class="source"><div class="source-tete"><b>${titre}</b>${pastille}</div>
    <div class="aide">${texte}</div>${boutons ? `<div class="ligne-boutons">${boutons}</div>` : ""}</div>`;
  bloc.innerHTML = `<div class="groupe-titre">D'OÙ VIENNENT LES DOSSIERS</div>
    ${ligne("ComptaZap", etat(cz.imports.length > 0, cz.imports.length ? "Importé" : "Non configuré"),
      cz.imports.length ? `${pluriel(cz.dossiers, "dossier")}, ${pluriel(cz.declarations, "déclaration")}. Derniers imports : `
        + cz.imports.map((x) => `${echap(prenom(x.par || x.personne))} le ${dateFr(x.recu_le)} à ${heureFr(x.recu_le)}`).join(" · ")
        : "Les bases de ComptaZap de chacun sont lues dans son navigateur (rien à installer) : régimes, dépôts passés et dépôts du mois. Facultatif.",
      `<button class="btn petit" data-a="cz">${icone("importer")} Importer depuis ComptaZap</button>`)}
    ${ligne("Fichier et saisie", etat(man.dossiers + man.declarations > 0, man.dossiers + man.declarations ? "En place" : "Rien pour l'instant"),
      `${pluriel(man.dossiers, "dossier saisi", "dossiers saisis")}, ${pluriel(man.declarations, "déclaration importée", "déclarations importées")}. `
        + "Sans ComptaZap : importez un fichier CSV (ou un tableau copié depuis Excel) de dossiers et, si vous les avez, des déclarations passées ; ou ajoutez les dossiers un par un.",
      `<button class="btn petit" data-a="fichier-dossiers">${icone("importer")} Fichier de dossiers</button>
       <button class="btn petit" data-a="fichier-declarations">${icone("importer")} Fichier de déclarations</button>
       <button class="btn petit" data-a="nouveau">${icone("plus")} Nouveau dossier</button>`)}
    <div class="groupe-titre">SERVICES RELIÉS (FACULTATIFS)</div>
    ${ligne("Connexion Microsoft", demo(s.microsoft.disponible, s.microsoft.disponible ? (s.microsoft.lie ? "Votre compte est lié" : "Disponible") : "Non configurée"),
      s.microsoft.configure ? "Chacun peut se connecter avec son compte Microsoft du cabinet (Paramètres › Sécurité pour lier le sien)."
        : "Réglage <code>microsoft_client_id</code> dans config.json : application déclarée dans Microsoft Entra. Sans elle, les mots de passe suffisent.")}
    ${ligne("PDF des déclarations (SharePoint)", demo(s.sharepoint.configure && !!s.sharepoint.compte, s.sharepoint.configure ? (s.sharepoint.compte ? `Relié : ${s.sharepoint.compte}` : "À relier") : "Non configuré"),
      s.sharepoint.configure ? `Dossier : ${echap(s.sharepoint.adresse)}. ${s.sharepoint.compte ? "Le bouton PDF ouvre la déclaration déposée." : "Connectez-vous une fois avec Microsoft pour ouvrir les PDF."}`
        : "Réglage <code>pdf_sharepoint</code> : adresse du dossier SharePoint où ComptaZap sauvegarde ses dossiers clients. Un bouton ouvre alors le PDF de chaque déclaration.")}
    ${ligne("Liens Pennylane", demo(s.pennylane.configure && !s.pennylane.erreur, s.pennylane.configure ? (s.pennylane.erreur ? "Erreur" : `${pluriel(s.pennylane.dossiers, "dossier")} retrouvé${s.pennylane.dossiers > 1 ? "s" : ""}`) : "Non configuré"),
      s.pennylane.configure ? (s.pennylane.erreur ? echap(s.pennylane.erreur) : "Chaque dossier retrouvé par son SIREN a son bouton « Ouvrir dans Pennylane ».")
        : "Réglage <code>pennylane_jeton</code> (jeton API cabinet) : bouton « Ouvrir dans Pennylane » sur chaque dossier. Sinon, un lien vers n'importe quel logiciel se saisit dans la fiche du dossier.")}`;
  $('[data-a="cz"]', bloc).onclick = () => fenetreImportCz();
  $('[data-a="fichier-dossiers"]', bloc).onclick = () => fenetreFichier("dossiers", () => sectionSources(bloc));
  $('[data-a="fichier-declarations"]', bloc).onclick = () => fenetreFichier("declarations", () => sectionSources(bloc));
  $('[data-a="nouveau"]', bloc).onclick = () => fenetreDossierSaisi(null, () => sectionSources(bloc));
}

// ---------- Sécurité : compte Microsoft (Entra ID, Authenticator), mode de connexion, dernières connexions ----------
const LIBELLES_SECURITE = {
  connexion: "Connexion", connexion_refusee: "Connexion refusée", connexion_bloquee: "Trop d'essais : bloqué", deconnexion: "Déconnexion",
  mot_de_passe_change: "Mot de passe changé", microsoft_lie: "Compte Microsoft lié", microsoft_delie: "Compte Microsoft délié",
  liaison_refusee: "Liaison refusée", mode_connexion: "Mode de connexion changé", sessions_fermees: "Autres sessions fermées",
};
const dateHeure = (iso) => new Date(iso).toLocaleString("fr-FR", { day: "2-digit", month: "2-digit", year: "numeric", hour: "2-digit", minute: "2-digit" });

async function sectionSecurite(bloc) {
  const titre = `<div class="groupe-titre">SÉCURITÉ DE LA CONNEXION · ${echap(S.moi.nom.toUpperCase())}</div>`;
  bloc.innerHTML = `${titre}<div class="aide">Chargement…</div>`;
  let s;
  try { s = await api("GET", "/api/securite"); } catch (e) { bloc.innerHTML = `${titre}<div class="alerte">${echap(e.message)}</div>`; return; }
  const ses = s.session;
  const moyen = (l) => l.methode === "microsoft" ? `Microsoft${l.mfa === true ? " + Authenticator" : l.mfa === false ? " (sans double auth.)" : ""}`
    : l.methode === "mot_de_passe" ? "Mot de passe" : "";
  bloc.innerHTML = `${titre}
    ${s.disponible || s.microsoft ? `<div class="ligne-service ${s.microsoft ? "ok" : ""}">${LOGO_MICROSOFT}<div>
      ${s.microsoft ? `<b>Compte Microsoft lié : ${echap(s.microsoft.adresse)}</b><br><span>Vous pouvez vous connecter avec Microsoft.</span>`
        : `<b>Compte Microsoft non lié</b><br><span>Liez-le pour vous connecter avec Microsoft (et ouvrir les PDF dans SharePoint, s'ils y sont).</span>`}</div>
      ${s.microsoft ? `<button class="btn petit fantome danger" data-a="delier">Délier</button>`
        : s.disponible ? `<a class="btn principal petit" href="/api/microsoft/lier">Lier mon compte Microsoft</a>` : ""}</div>` : ""}
    <div class="session-actuelle">${icone(ses.mfa ? "bouclierOk" : "bouclier")}<span>Cette session : <b>${echap(moyen(ses) || "Mot de passe")}</b>.
      Fermée après ${Math.round(s.duree.inactivite / 3600)} h sans activité, et au plus après ${Math.round(s.duree.max / 3600)} h.</span></div>
    ${s.disponible ? `<div class="champ"><label>Mode de connexion de l'équipe</label>
      <div class="choix-mode">${Object.entries(s.modes).map(([k, l]) => `<label class="case"><input type="radio" name="mode" value="${k}" ${s.mode === k ? "checked" : ""}>
        <span><b>${echap(l)}</b>${k === "microsoft_mfa" ? " · recommandé" : ""}</span></label>`).join("")}</div>
      <small class="aide">Comptes : ${s.comptes.map((c) => `${echap(c.nom)}${c.lie ? " (Microsoft lié)" : ""}`).join(", ")}.
        En cas de souci avec Microsoft : data/parametres.json › « ModeConnexion » : "".</small>
      <div class="msg-erreur" data-err="mode"></div></div>`
      : `<div class="champ"><label>Équipe</label><div class="aide">${s.comptes.map((c) => echap(c.nom)).join(", ")}. Un compte de plus : ajoutez-le au réglage
        <code>comptes</code> de config.json, puis <code>php outils/initialiser.php</code>.</div></div>`}
    ${s.mot_de_passe ? `<div class="champ"><label>Mot de passe</label>
      <div class="grille2">${champ("ancien", "Mot de passe actuel", saisie("ancien", "", 'type="password" autocomplete="current-password"'))}
        ${champ("nouveau", "Nouveau mot de passe (12 caractères, majuscule, minuscule, chiffre, caractère spécial)", saisie("nouveau", "", 'type="password" autocomplete="new-password"'))}</div>
      <div><button class="btn petit" data-a="mdp">Changer mon mot de passe</button></div></div>` : ""}
    <div class="champ"><label>Dernières connexions à votre compte</label>
      ${s.journal.length ? `<table class="journal-securite"><thead><tr><th>Date</th><th>Événement</th><th>Moyen</th><th>Navigateur</th><th>Adresse IP</th></tr></thead><tbody>
        ${s.journal.map((l) => `<tr class="${l.evt.includes("refus") || l.evt.includes("bloq") ? "refus" : ""}"><td>${dateHeure(l.t)}</td>
          <td>${echap(LIBELLES_SECURITE[l.evt] || l.evt)}${l.motif ? ` <span class="muted">(${echap(l.motif)})</span>` : ""}</td>
          <td>${echap(moyen(l))}</td><td>${echap(l.nav || "")}</td><td>${echap(l.ip || "")}</td></tr>`).join("")}</tbody></table>`
        : `<div class="aide">Rien pour l'instant.</div>`}
      <small class="aide">Journal gardé 12 mois.</small>
      <div><button class="btn petit" data-a="fermer">Fermer mes sessions sur les autres navigateurs</button></div></div>`;
  $('[data-a="delier"]', bloc)?.addEventListener("click", async () => {
    if (!await confirmer({ titre: "Délier votre compte Microsoft ?", texte: "Vous pourrez le lier de nouveau ici.", oui: "Délier", danger: true })) return;
    try { await api("POST", "/api/securite/delier"); toast("Compte Microsoft délié."); sectionSecurite(bloc); }
    catch (e) { if (e.champs?.microsoft) toast(e.champs.microsoft, { erreur: true, duree: 7000 }); else signalerErreur(e); }
  });
  $$('[name="mode"]', bloc).forEach((r) => r.addEventListener("change", async () => {
    try { await api("POST", "/api/securite/mode", { mode: r.value }); toast("Mode de connexion enregistré."); sectionSecurite(bloc); }
    catch (e) { $('[data-err="mode"]', bloc).textContent = e.champs?.mode || e.message; $$('[name="mode"]', bloc).forEach((x) => { x.checked = x.value === s.mode; }); }
  }));
  $('[data-a="mdp"]', bloc)?.addEventListener("click", async () => {
    const g = $('[data-a="mdp"]', bloc).closest(".champ");
    try {
      await api("POST", "/api/mot-de-passe", { ancien: $('[name="ancien"]', bloc).value, nouveau: $('[name="nouveau"]', bloc).value });
      $('[name="ancien"]', bloc).value = $('[name="nouveau"]', bloc).value = ""; erreursChamps(g, {}); toast("Mot de passe changé.");
    } catch (e) { if (e.champs) erreursChamps(g, e.champs); else signalerErreur(e); }
  });
  $('[data-a="fermer"]', bloc).onclick = async () => {
    try { await api("POST", "/api/securite/fermer-sessions"); toast("Vos autres sessions sont fermées."); sectionSecurite(bloc); } catch (e) { signalerErreur(e); }
  };
}
