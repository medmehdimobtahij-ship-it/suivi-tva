/* Suivi TVA · l'écran du mois : ce qu'il faut déclarer (d'après ComptaZap, un fichier ou la saisie) et l'avancement des dossiers.
   Commun à toute l'équipe : qui, statut de travail, priorité, notes du mois ; remarque générale, personne par défaut, régime
   retenu et coordonnées dans la fiche du dossier. Chaque changement n'enregistre QUE son champ ; une remarque modifiée entre-temps
   par un autre n'est jamais écrasée.
   Sources : les bases de ComptaZap du PC (%APPDATA%\comptazap\data), lues par le navigateur (sql.js, rien d'installé) et envoyées
   au site ; ou un fichier CSV (tableau copié depuis Excel accepté) ; ou la saisie à la main. */
"use strict";

const T = { d: null, mois: null, filtre: "a_faire", recherche: "" };
const TVA_FILTRES = [["a_faire", "À déclarer"], ["urgents", "Urgents"], ["retard", "En retard"],
  ["declarees", "Déclarées"], ["tous", "Tous"], ["sans", "Sans déclaration"]];
const prenom = (nom) => String(nom || "").split(" ")[0];
const aujourdhuiIso = () => { const d = new Date(); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}-${String(d.getDate()).padStart(2, "0")}`; };

async function chargerTva() {
  T.d = await api("GET", "/api/tva" + (T.mois ? `?mois=${T.mois}` : ""));
  T.mois = T.d.mois;
  return T.d;
}

function pageTva(zone) {
  zone.classList.add("page-outil");
  zone.innerHTML = `<div class="barre">
      <div class="mois-tva"><button class="rond petit-rond" data-a="prec" title="Mois précédent">${icone("retour")}</button>
        <b id="mois-tva">…</b><button class="rond petit-rond" data-a="suiv" title="Mois suivant">${icone("chevron")}</button></div>
      <button class="btn principal" data-a="importer">${icone("importer")} Importer ${icone("bas")}</button>
      <button class="rond petit-rond" data-a="nouveau" title="Nouveau dossier (saisi à la main)">${icone("plus")}</button>
      <label class="recherche">${icone("recherche")}<input class="saisie" placeholder="Dossier, SIREN, e-mail, note…" value="${echap(T.recherche)}"></label>
      <div class="segments" id="filtre-tva"><span class="pilule"></span>
        ${TVA_FILTRES.map(([v, l]) => `<button data-v="${v}">${l} <span class="compte" data-n="${v}"></span></button>`).join("")}</div>
      <span class="espace"></span><span class="info" id="info-tva"></span>
    </div>
    <div class="zone-bandeaux"></div>
    <div class="tableau outil" id="tableau-tva"><div class="chargement">Lecture des dossiers…</div></div>
    <div class="pied-page"><span id="avancement-tva" class="avancement-tva"></span><span class="espace"></span>
      <span class="legende"><i class="pt rouge"></i>En retard<i class="pt orange"></i>Échéance dans 3 jours<i class="pt vert"></i>Déclarée</span></div>`;
  const champ = $(".recherche input", zone);
  champ.oninput = apresFrappe(() => { T.recherche = champ.value; remplirTva(); });
  segments($("#filtre-tva", zone), T.filtre, (v) => { T.filtre = v; remplirTva(true); });
  $('[data-a="prec"]', zone).onclick = () => changerMoisTva(T.d?.precedent);
  $('[data-a="suiv"]', zone).onclick = () => changerMoisTva(T.d?.suivant);
  $('[data-a="importer"]', zone).onclick = (ev) => menuImport(ev.currentTarget);
  $('[data-a="nouveau"]', zone).onclick = () => fenetreDossierSaisi(null);
  chargerTva().then(() => remplirTva()).catch((e) => {
    const t = $("#tableau-tva");
    if (t) t.innerHTML = `<div class="vide-tableau"><b>Lecture impossible</b><span>${echap(e.message)}</span></div>`;
  });
  // Relecture toutes les minutes : on voit ce que les autres viennent de changer (jamais pendant une saisie ou une fenêtre ouverte)
  S.minuteur = setInterval(() => relectureAuto(() => {
    if (S.page === "tva" && !$(".voile") && !$(".menu-flottant")) chargerTva().then(() => remplirTva()).catch(() => {});
  }), 60000);
}

/** Les trois façons d'alimenter le suivi : ComptaZap, fichier de dossiers, fichier de déclarations passées. */
function menuImport(ancre) {
  menu(ancre, [
    ["Importer depuis ComptaZap", () => importerComptaZap()],
    ["Fichier de dossiers (CSV, Excel)", () => fenetreFichier("dossiers")],
    ["Fichier de déclarations passées", () => fenetreFichier("declarations")],
    "-",
    ["Nouveau dossier saisi à la main", () => fenetreDossierSaisi(null)],
  ]);
}

async function changerMoisTva(mois) {
  if (!mois) return;
  T.mois = mois;
  $("#mois-tva").textContent = "…";
  try { await chargerTva(); remplirTva(true); } catch (e) { signalerErreur(e); }
}

const filtresTva = {
  a_faire: (l) => !l.fait && !l.depose && !l.plus_suivi,
  urgents: (l) => !l.fait && !l.depose && !l.plus_suivi && l.priorite === "urgent",
  retard: (l) => l.alerte === "retard" && !l.plus_suivi,
  declarees: (l) => l.fait,
  tous: () => true,
};

function lignesTva() {
  const q = T.recherche.trim().toLowerCase();
  const cherche = (l) => !q || `${l.nom} ${l.siren} ${l.email || ""} ${l.remarque?.texte || ""} ${l.remarque_dossier?.texte || ""} ${Object.values(l.notes || {}).map((n) => n.texte).join(" ")}`
    .toLowerCase().includes(q);
  if (T.filtre === "sans") return T.d.sans.filter(cherche);
  return T.d.lignes.filter((l) => filtresTva[T.filtre](l) && cherche(l));
}

function remplirTva(doux = false) {
  if (S.page !== "tva" || !T.d || !$("#tableau-tva")) return;
  const d = T.d, c = d.chiffres;
  $("#mois-tva").textContent = d.libelle;
  $("#info-tva").textContent = d.sources?.length
    ? "ComptaZap : " + d.sources.map((x) => `${prenom(x.par || d.personnes[x.personne] || x.personne)} le ${dateFr(x.recu_le)} à ${heureFr(x.recu_le)}`).join(" · ")
    : "";
  entete([chiffre(`${c.declarees}/${c.total}`, "déclarées", "vert"), c.deposees ? chiffre(c.deposees, "déclarées, en attente", "vert") : "", c.retard ? chiffre(c.retard, "en retard", "rouge") : "",
    c.bientot ? chiffre(c.bientot, "échéance dans 3 jours", "orange") : "", chiffre(c.urgentes, "urgents", "violet"),
    c.attente ? chiffre(c.attente, "en attente de pièces") : ""].join(""));
  $("#avancement-tva").innerHTML = c.par_personne.map((p) => `<span class="pastille" title="Déclarations du mois suivies par ${echap(p.nom)}">
    ${echap(prenom(p.nom))} : ${p.declarees}/${p.total}</span>`).join("");
  for (const [v] of TVA_FILTRES) {
    const n = v === "sans" ? d.sans.length : d.lignes.filter(filtresTva[v]).length;
    const z = $(`[data-n="${v}"]`); if (z) z.textContent = n;
  }
  segmentsReplacer($("#filtre-tva"));
  const lignes = lignesTva();
  const zone = $("#tableau-tva"), defilement = $(".corps-tableau", zone)?.scrollTop || 0;
  if (!d.lignes.length && !d.sans.length) {
    zone.innerHTML = `<div class="vide-tableau"><b>Aucun dossier pour l'instant</b>
      <span>Importez les bases de ComptaZap, un fichier de vos dossiers (CSV ou tableau Excel), ou ajoutez-les un par un.</span>
      <div class="ligne-boutons"><button class="btn principal" data-a="cz">${icone("importer")} Depuis ComptaZap</button>
        <button class="btn" data-a="fichier">${icone("importer")} Fichier de dossiers</button>
        <button class="btn" data-a="nouveau">${icone("plus")} Nouveau dossier</button></div></div>`;
    $('[data-a="cz"]', zone).onclick = () => importerComptaZap();
    $('[data-a="fichier"]', zone).onclick = () => fenetreFichier("dossiers");
    $('[data-a="nouveau"]', zone).onclick = () => fenetreDossierSaisi(null);
    return;
  }
  if (!lignes.length) {
    zone.innerHTML = `<div class="vide-tableau"><b>Aucun dossier</b><span>${T.filtre === "a_faire" ? "Tout est déclaré pour ce mois." : "Aucun dossier ne correspond au filtre ou à la recherche."}</span></div>`;
    return;
  }
  zone.innerHTML = T.filtre === "sans"
    ? `<div class="corps-tableau"><table class="table-tva"><thead><tr><th>Dossier</th><th>Régime de la source</th><th>Régime retenu</th><th>Remarque générale</th><th></th></tr></thead>
        <tbody>${lignes.map(ligneSansTva).join("")}</tbody></table></div>`
    : `<div class="corps-tableau"><table class="table-tva"><thead><tr><th>Dossier</th><th>Déclaration</th><th>Date limite</th><th>Dépôt</th>
        <th>Statut</th><th>Qui</th><th>Priorité</th><th>Notes du mois</th><th></th></tr></thead>
        <tbody>${lignes.map(ligneTva).join("")}</tbody></table></div>`;
  const corps = $(".corps-tableau", zone);
  corps.scrollTop = defilement;
  if (doux && MOUVEMENT) corps.animate([{ opacity: 0.25 }, { opacity: 1 }], { duration: 240, easing: "cubic-bezier(.33,1,.68,1)" });
  brancherTva($("tbody", zone), lignes);
}

function celluleDateTva(l) {
  const date = `<span>${echap(dateFr(l.date_limite))}</span>`;
  if (l.alerte === "retard") return `${date} <span class="pastille p-rouge" title="Date limite dépassée et rien de déposé">Retard ${-l.jours} j</span>`;
  if (l.alerte === "bientot") return `${date} <span class="pastille p-orange">${l.jours ? `J-${l.jours}` : "Aujourd'hui"}</span>`;
  return date;
}

/** Dépôt : lu dans les déclarations importées (lecture seule, bouton PDF) ; pour un dossier saisi, coché à la main. */
function celluleDepotTva(l) {
  const p = l.depot;
  if (!p) return l.manuel ? `<button class="btn petit fantome" data-a="cocher" title="Pas de déclaration importée pour ce dossier : à cocher une fois déposée">${icone("coche")} Marquer déclarée</button>`
    : '<span class="doux">Non déposée</span>';
  if (p.source === "manuel") {
    return `<span class="depot-tva"><span class="pastille ${p.en_retard ? "p-orange" : "p-vert"}" title="${echap(p.mode)}">Déclarée le ${echap(dateFr(p.le))}</span>
      <button class="rond petit-rond" data-a="decocher" title="Déclarée à la main : annuler">${icone("fermer")}</button></span>`;
  }
  const montant = p.montant === null ? "" : p.credit ? `crédit ${euros(Math.round(p.montant * 100))}` : euros(Math.round(p.montant * 100));
  const titre = [`Déposée le ${dateFr(p.le, true)}${p.heure ? ` à ${p.heure}` : ""}`, p.formulaire, p.mode, p.source === "fichier" ? "d'après le fichier importé" : "d'après ComptaZap",
    p.rectificative ? "rectificative ensuite" : "", p.en_retard ? `après la date limite (${dateFr(l.date_limite, true)})` : ""].filter(Boolean).join(" · ");
  return `<span class="depot-tva"><span class="pastille ${p.en_retard ? "p-orange" : "p-vert"}" title="${echap(titre)}">Déclarée le ${echap(dateFr(p.le))}</span>${montant ? ` <small class="doux">${echap(montant)}</small>` : ""}
    ${T.d.pdf ? boutonPdfTva() : ""}</span>`;
}

const boutonPdfTva = () => `<button class="rond petit-rond bouton-pdf" data-a="pdf" title="Ouvrir la déclaration (PDF de la sauvegarde ComptaZap dans SharePoint)">${icone("pdf")}</button>`;

/** Notes du mois : une par personne (+ l'ancienne remarque du mois, s'il y en a une). */
function notesTva(l) {
  const notes = Object.entries(l.notes || {}).filter(([, n]) => n?.texte);
  if (l.remarque?.texte) notes.push(["", l.remarque]);
  return notes;
}

function celluleNotesTva(l) {
  const notes = notesTva(l);
  const titre = notes.length ? notes.map(([, n]) => `${prenom(n.par)} : ${n.texte}`).join("\n\n") : "Écrire une note pour ce mois";
  const qui = notes.map(([id, n]) => `<span class="initiale-note ${id === T.d.moi ? "moi" : ""}">${echap(prenom(n.par).slice(0, 1).toUpperCase())}</span>`).join("");
  const apercu = notes.length ? echap(notes[0][1].texte) : "Notes";
  return `<button class="bouton-notes ${notes.length ? "pleines" : ""}" data-a="notes" title="${echap(titre)}">${icone("note")}${qui}<span class="apercu-note">${apercu}</span></button>`;
}

/** Lien vers le dossier dans le logiciel comptable : celui saisi dans la fiche, sinon Pennylane (retrouvé par le SIREN). */
function lienDossierTva(siren, lien, texte = "") {
  const href = lien || T.d?.pennylane?.[siren];
  if (!href) return "";
  const titre = lien ? "Ouvrir le dossier (lien de la fiche)" : "Ouvrir le dossier dans Pennylane";
  return texte ? `<a class="btn petit" href="${echap(href)}" target="_blank" rel="noopener">${icone("ouvrir")} ${texte}</a>`
    : `<a class="rond petit-rond" href="${echap(href)}" target="_blank" rel="noopener" title="${titre}">${icone("ouvrir")}</a>`;
}

const optionsQui = () => ({ "": "Personne", ...Object.fromEntries(Object.entries(T.d.personnes).map(([id, nom]) => [id, nom])) });
const optionsQuiCourts = () => ({ "": "—", ...Object.fromEntries(Object.entries(T.d.personnes).map(([id, nom]) => [id, prenom(nom)])) });

function ligneTva(l) {
  const note = l.remarque_dossier?.texte ? `<span class="note-dossier" title="${echap(`Remarque générale : ${l.remarque_dossier.texte}`)}">●</span>` : "";
  return `<tr data-cle="${echap(l.cle)}" data-statut="${echap(l.statut)}" data-priorite="${echap(l.priorite)}" class="${l.depot ? "envoyee" : ""} ${l.plus_suivi ? "plus-suivi" : ""}">
    <td class="nom"><button class="lien-dossier" data-a="fiche">${echap(l.nom)}</button>${note}<small>${echap(l.siren)}${l.source === "manuel" ? " · saisi" : ""}${l.plus_suivi ? " · plus suivi" : ""}${l.force ? " · régime forcé" : ""}</small></td>
    <td>${echap(l.libelle)}</td>
    <td class="date-tva">${celluleDateTva(l)}</td>
    <td>${celluleDepotTva(l)}</td>
    <td>${l.depot ? '<span class="pastille statut-tva" data-statut="declare" title="Dépôt fait">Déclaré</span>' : '<span data-choix="statut"></span>'}</td>
    <td><span data-choix="qui"></span></td>
    <td><span data-choix="priorite"></span></td>
    <td class="notes-tva">${celluleNotesTva(l)}</td>
    <td class="actions-tva">${l.email ? `<a class="rond petit-rond" href="mailto:${echap(l.email)}" title="Écrire à ${echap(l.email)}">${icone("mail")}</a>` : ""}${lienDossierTva(l.siren, l.lien)}<button class="rond petit-rond" data-a="fiche" title="Fiche du dossier : coordonnées, remarque générale, déclarations, historique">${icone("dossier")}</button></td></tr>`;
}

function ligneSansTva(x) {
  return `<tr data-siren="${echap(x.siren)}" class="${x.plus_suivi ? "plus-suivi" : ""}">
    <td class="nom"><button class="lien-dossier" data-a="fiche">${echap(x.nom)}</button><small>${echap(x.siren)}${x.source === "manuel" ? " · saisi" : ""}</small></td>
    <td class="doux">${echap(x.regime || "Inconnu")}</td>
    <td><span data-choix="regime"></span></td>
    <td class="doux">${x.remarque_dossier?.texte ? echap(x.remarque_dossier.texte) : ""}</td>
    <td class="actions-tva">${lienDossierTva(x.siren, x.lien)}<button class="rond petit-rond" data-a="fiche" title="Fiche du dossier">${icone("dossier")}</button></td></tr>`;
}

function brancherTva(tbody, lignes) {
  if (T.filtre === "sans") {
    const parSiren = Object.fromEntries(lignes.map((x) => [x.siren, x]));
    for (const tr of $$("tr", tbody)) {
      const x = parSiren[tr.dataset.siren];
      $('[data-choix="regime"]', tr).replaceWith(choixMini(T.d.regimes, x.force, (v) => modifierTva(x.siren, null, "regime", v),
        { titre: "Régime retenu pour savoir quoi déclarer (la source se trompe, ou le dossier a changé de régime)" }));
    }
    tbody.onclick = (ev) => { const b = ev.target.closest("[data-a='fiche']"); if (b) ficheTva(b.closest("tr").dataset.siren); };
    return;
  }
  const parCle = Object.fromEntries(lignes.map((l) => [l.cle, l]));
  for (const tr of $$("tr", tbody)) {
    const l = parCle[tr.dataset.cle];
    const statut = choixMini(T.d.statuts, l.statut_travail, (v) => { statut.dataset.statut = tr.dataset.statut = v; modifierTva(l.siren, T.mois, "statut", v); },
      { titre: "Où en est le dossier" });
    statut.classList.add("statut-tva"); statut.dataset.statut = l.statut_travail;
    $('[data-choix="statut"]', tr)?.replaceWith(statut);
    $('[data-choix="qui"]', tr).replaceWith(choixMini(optionsQui(), l.qui, (v) => modifierTva(l.siren, T.mois, "qui", v),
      { courts: optionsQuiCourts(), titre: l.qui_mois ? "Qui s'en occupe ce mois-ci" : "Qui s'en occupe (personne par défaut du dossier)" }));
    const priorite = choixMini(T.d.priorites, l.priorite, (v) => { priorite.dataset.priorite = tr.dataset.priorite = v; modifierTva(l.siren, T.mois, "priorite", v); },
      { courts: { urgent: "Urgent", normal: "Normal", attendre: "Attendre" }, titre: "Ordre de traitement du mois" });
    priorite.classList.add("priorite-tva"); priorite.dataset.priorite = l.priorite;
    $('[data-choix="priorite"]', tr).replaceWith(priorite);
  }
  tbody.onclick = (ev) => {
    const b = ev.target.closest("[data-a]"); if (!b) return;
    const l = parCle[b.closest("tr").dataset.cle];
    if (b.dataset.a === "fiche") ficheTva(l.siren);
    if (b.dataset.a === "notes") fenetreNotesTva(l);
    if (b.dataset.a === "pdf") ouvrirPdfTva(l.siren, { formulaire: l.depot.formulaire, debut: l.depot.periode_debut, fin: l.depot.periode_fin, depot: l.depot.date_depot });
    if (b.dataset.a === "cocher") fenetreCocherDepot(l);
    if (b.dataset.a === "decocher") confirmer({ titre: "Annuler « Déclarée » ?", texte: `${echap(l.nom)} · ${echap(l.libelle)}`, oui: "Annuler le dépôt" })
      .then((oui) => oui && modifierTva(l.siren, T.mois, "depose", { type: l.type, le: "" }));
  };
}

/** Dossier saisi sans déclaration importée : « Déclarée » cochée à la main, avec la date du dépôt. */
function fenetreCocherDepot(l) {
  const f = fenetre({ titre: "Marquer déclarée", sous: `${echap(l.nom)} · ${echap(l.libelle)}`, classe: "petite",
    corps: champ("le", "Déposée le", saisie("le", aujourdhuiIso(), `type="date" max="${aujourdhuiIso()}"`)),
    pied: '<button class="btn" data-a="non">Annuler</button><button class="btn principal" data-a="oui">Enregistrer</button>' });
  $('[data-a="non"]', f).onclick = () => f.fermer();
  $('[data-a="oui"]', f).onclick = async () => {
    if (await modifierTva(l.siren, T.mois, "depose", { type: l.type, le: $('[name="le"]', f).value })) { toast("Déclaration marquée déposée."); f.fermer(); }
  };
}

/** Pop-up des notes du mois : une plage par personne ; chacun écrit la sienne, lit celle des autres. */
function fenetreNotesTva(l) {
  const moi = T.d.moi, notes = l.notes || {};
  const plages = Object.entries(T.d.personnes).map(([id, nom]) => {
    const n = notes[id], mienne = id === moi;
    return `<div class="plage-note ${mienne ? "mienne" : ""}"><div class="tete-note"><span class="initiale-note ${mienne ? "moi" : ""}">${echap(prenom(nom).slice(0, 1).toUpperCase())}</span>
        <b>${echap(prenom(nom))}</b>${mienne ? '<span class="doux">(vous)</span>' : ""}<span class="espace"></span>
        <span class="doux">${n?.le ? `${echap(dateFr(n.le, true))} à ${echap(heureFr(n.le))}` : ""}</span></div>
      <textarea class="saisie" data-id="${echap(id)}" maxlength="2000" rows="${mienne ? 6 : 4}" ${mienne ? "" : "readonly"}
        placeholder="${mienne ? "Pièces manquantes, question, point à vérifier…" : `${echap(prenom(nom))} n'a rien écrit pour ce mois.`}">${echap(n?.texte || "")}</textarea></div>`;
  }).join("");
  const ancienne = l.remarque?.texte ? `<div class="plage-note ancienne"><div class="tete-note"><b>Remarque du mois (avant les notes)</b><span class="espace"></span>
      <span class="doux">${echap(prenom(l.remarque.par))}, ${echap(dateFr(l.remarque.le, true))}</span></div><div class="texte-ancien">${echap(l.remarque.texte)}</div></div>` : "";
  const f = fenetre({ titre: `Notes · ${echap(l.nom)}`, sous: `${echap(l.libelle)} · ${echap(T.d.libelle)}`, classe: "moyenne",
    corps: `<div class="notes-mois">${plages}${ancienne}</div>`,
    pied: `<button class="btn" data-a="annuler">Fermer</button>${T.d.personnes[moi] ? '<button class="btn principal" data-a="ok">Enregistrer ma note</button>' : ""}` });
  const champNote = $(`textarea[data-id="${CSS.escape(moi)}"]`, f);
  if (champNote) { champNote.focus(); champNote.setSelectionRange(champNote.value.length, champNote.value.length); }
  $('[data-a="annuler"]', f).onclick = () => f.fermer();
  const ok = $('[data-a="ok"]', f);
  if (ok) ok.onclick = async () => {
    ok.disabled = true;
    if (await modifierTva(l.siren, T.mois, "note", champNote.value.trim())) { toast("Note enregistrée."); f.fermer(); }
    ok.disabled = false;
  };
}

/** Ouvre le PDF de la déclaration dans un nouvel onglet (onglet ouvert tout de suite : sinon le navigateur le bloque). */
async function ouvrirPdfTva(siren, d) {
  const onglet = window.open("", "_blank");
  if (onglet) { onglet.opener = null; onglet.document.title = "Déclaration TVA"; onglet.document.body.textContent = "Recherche de la déclaration dans SharePoint…"; }
  try {
    const r = await api("GET", "/api/tva/pdf?" + new URLSearchParams({ siren, formulaire: d.formulaire || "", debut: d.debut || "", fin: d.fin || "", depot: d.depot || "" }));
    if (onglet) onglet.location.href = r.url; else location.assign(r.url);
  } catch (e) {
    onglet?.close();
    signalerErreur(e);
  }
}

/** Enregistre UN champ ; relit ensuite pour voir aussi ce que les autres ont changé. */
async function modifierTva(siren, mois, champ, valeur, avant) {
  try {
    await api("POST", "/api/tva/suivi", { siren, mois, champ, valeur, ...(avant !== undefined ? { avant } : {}) });
    await chargerTva(); remplirTva();
    return true;
  } catch (e) {
    if (e.statut === 409) { toast(e.message, { erreur: true, duree: 8000 }); await chargerTva().catch(() => {}); remplirTva(); return false; }
    signalerErreur(e); remplirTva();
    return false;
  }
}

// ---------- Fiche du dossier ----------
const LIBELLES_CHAMPS_TVA = { remarque: "Remarque", note: "Note du mois", qui: "Qui", statut: "Statut", priorite: "Priorité", plus_suivi: "Plus suivi",
  regime: "Régime retenu", depose: "Déclarée (à la main)", coordonnees: "Coordonnées", dossier: "Dossier saisi", dossier_cree: "Dossier créé",
  dossier_retire: "Dossier retiré" };
function valeurJournalTva(champ, v) {
  if (v === null || v === "" || v === undefined) return "—";
  if (champ === "statut") return T.d.statuts[v] || { declare: "Déclaré", en_cours: "À réviser" }[v] || v;
  if (champ === "priorite") return T.d.priorites[v] || v;
  if (champ === "qui") return prenom(T.d.personnes[v] || v);
  if (champ === "regime") return T.d.regimes[v] || v;
  if (champ === "plus_suivi") return v ? "oui" : "non";
  return String(v);
}

async function ficheTva(siren) {
  let x;
  try { x = await api("GET", `/api/tva/dossier?siren=${encodeURIComponent(siren)}`); } catch (e) { return signalerErreur(e); }
  const s = x.suivi || {}, co = x.coordonnees || {};
  const remarque = s.remarque?.texte || "";
  const montant = (d) => d.montant === null ? "" : (d.credit ? "crédit " : "") + euros(Math.round(d.montant * 100));
  const source = x.source === "manuel" ? "saisi" : "ComptaZap";
  const f = fenetre({ titre: echap(x.nom), sous: [x.siren, x.regime, x.activite, source].filter(Boolean).map(echap).join(" · "), classe: "large",
    corps: `<div class="fiche-tva">
      <div class="groupe"><div class="groupe-titre">RÉGLAGES DU DOSSIER</div>
        <div class="reglages-tva">
          <label>Régime retenu <span data-choix="regime"></span></label>
          <label>Suivi par <span data-choix="qui"></span></label>
          <label class="case"><input type="checkbox" data-a="plus-suivi" ${s.plus_suivi ? "checked" : ""}> Plus suivi (dossier parti, déclaré ailleurs…)</label>
          ${x.source === "manuel" ? `<button class="btn petit" data-a="modifier">Modifier le dossier saisi</button>` : ""}
          ${lienDossierTva(x.siren, co.lien, co.lien ? "Ouvrir le dossier" : "Ouvrir dans Pennylane")}</div></div>
      <div class="groupe"><div class="groupe-titre">COORDONNÉES</div>
        <div class="grille2">${champ("contact", "Contact", saisie("contact", co.contact || "", 'maxlength="200"'))}
          ${champ("email", "E-mail", saisie("email", co.email || "", 'type="email" maxlength="200"'))}
          ${champ("telephone", "Téléphone", saisie("telephone", co.telephone || "", 'maxlength="200"'))}
          ${champ("lien", "Lien vers le dossier (logiciel comptable)", saisie("lien", co.lien || "", 'placeholder="https://…" maxlength="500"'))}</div>
        <div class="ligne-actions">${co.email ? `<a class="btn petit" href="mailto:${echap(co.email)}">${icone("mail")} Écrire</a>` : ""}<span class="espace"></span>
          <button class="btn petit" data-a="coordonnees">Enregistrer les coordonnées</button></div></div>
      ${x.dus.length ? `<div class="groupe"><div class="groupe-titre">RESTE À PAYER (COMPTE FISCAL)</div>
        ${x.dus.map((d) => `<div>${echap(d.reference)} · ${d.limite ? `limite ${echap(dateFr(d.limite, true))} · ` : ""}<b class="rouge">${euros(Math.round(d.solde * 100))}</b></div>`).join("")}</div>` : ""}
      <div class="groupe"><div class="groupe-titre">DÉCLARATIONS IMPORTÉES</div>
        ${x.declarations.length ? `<table class="mini-table"><thead><tr><th>Période</th><th>Formulaire</th><th>Déposée le</th><th>Limite</th><th class="droite">Montant</th><th></th></tr></thead><tbody>
          ${x.declarations.map((d, i) => `<tr class="${d.depot && d.limite && d.depot > d.limite ? "orange" : ""}"><td>${echap(d.periode)}${/rectificat/i.test(d.type_depot) ? ' <small class="doux">rectificative</small>' : ""}${d.source === "fichier" ? ' <small class="doux">fichier</small>' : ""}</td>
            <td>${echap(d.formulaire)}</td><td>${d.depot ? echap(dateFr(d.depot, true)) : "—"}</td><td>${d.limite ? echap(dateFr(d.limite, true)) : "—"}</td>
            <td class="droite">${echap(montant(d))}</td><td class="droite">${d.depot && T.d.pdf ? boutonPdfTva().replace('data-a="pdf"', `data-a="pdf" data-i="${i}"`) : ""}</td></tr>`).join("")}</tbody></table>`
          : `<span class="doux">Aucune déclaration importée${x.source === "manuel" ? ` : échéance d'après le régime et le jour limite saisis${x.jour ? ` (le ${x.jour})` : " (le 24 par défaut)"}.` : "."}</span>`}</div>
      <details class="groupe historique-tva"><summary class="groupe-titre">HISTORIQUE <span class="doux">· ${x.journal.length ? `${x.journal.length} modification${x.journal.length > 1 ? "s" : ""}, la dernière par ${echap(prenom(x.journal[0].par))} le ${echap(dateFr(x.journal[0].t.slice(0, 10)))}` : "aucune modification"}</span></summary>
        ${x.journal.map((j) => `<div class="journal-tva"><span class="doux">${echap(dateFr(j.t.slice(0, 10)))} ${echap(j.t.slice(11, 16))}</span>
          <b>${echap(prenom(j.par))}</b> ${echap(LIBELLES_CHAMPS_TVA[j.champ] || j.champ)}${j.mois ? ` (${echap(j.mois.split("-").reverse().join("/"))})` : ""} :
          ${echap(valeurJournalTva(j.champ, j.avant).slice(0, 60))} → <b>${echap(valeurJournalTva(j.champ, j.apres).slice(0, 60))}</b></div>`).join("")}</details>
      <div class="groupe remarque-generale"><div class="groupe-titre">REMARQUE GÉNÉRALE</div>
        <textarea class="saisie" id="remarque-dossier" maxlength="2000" rows="5" placeholder="À savoir sur ce dossier, tous les mois (banque manquante, client qui tarde…)">${echap(remarque)}</textarea>
        <div class="ligne-actions"><span class="doux">${s.remarque?.par ? `Écrite par ${echap(s.remarque.par)} le ${echap(dateFr(s.remarque.le, true))} à ${echap(heureFr(s.remarque.le))}` : ""}</span>
          <span class="espace"></span><button class="btn petit principal" data-a="remarque">Enregistrer</button></div></div>
    </div>` });
  // La fiche s'ouvre en haut, sans curseur placé d'office
  setTimeout(() => { if (document.activeElement?.closest(".fiche-tva")) document.activeElement.blur(); $(".f-corps", f).scrollTop = 0; }, 90);
  $(".mini-table", f)?.addEventListener("click", (ev) => {
    const b = ev.target.closest('[data-a="pdf"]'); if (!b) return;
    const d = x.declarations[+b.dataset.i];
    ouvrirPdfTva(x.siren, { formulaire: d.formulaire, debut: d.periode_debut, fin: d.periode_fin, depot: d.date_depot });
  });
  $('[data-choix="regime"]', f).replaceWith(choixMini(T.d.regimes, s.regime || "", (v) => modifierTva(x.siren, null, "regime", v)));
  $('[data-choix="qui"]', f).replaceWith(choixMini(optionsQui(), s.qui || "", (v) => modifierTva(x.siren, null, "qui", v),
    { titre: "Personne par défaut, chaque mois (le suivi du mois peut en désigner une autre)" }));
  $('[data-a="plus-suivi"]', f).onchange = (ev) => modifierTva(x.siren, null, "plus_suivi", ev.target.checked);
  $('[data-a="modifier"]', f)?.addEventListener("click", () => { f.fermer(); fenetreDossierSaisi(x); });
  $('[data-a="coordonnees"]', f).onclick = async (ev) => {
    const b = ev.currentTarget, g = b.closest(".groupe"); b.disabled = true;
    try {
      const r = await api("POST", "/api/tva/coordonnees", { siren: x.siren, ...valeurs(g) });
      erreursChamps(g, {}); toast(r.inchange ? "Rien n'a changé." : "Coordonnées enregistrées."); await chargerTva(); remplirTva();
    } catch (e) { if (e.champs) erreursChamps(g, e.champs); else signalerErreur(e); }
    b.disabled = false;
  };
  $('[data-a="remarque"]', f).onclick = async (ev) => {
    const b = ev.currentTarget; b.disabled = true;
    const ok = await modifierTva(x.siren, null, "remarque", $("#remarque-dossier", f).value, remarque);
    b.disabled = false;
    if (ok) { toast("Remarque enregistrée."); f.fermer(); }
    else { f.fermer(); ficheTva(x.siren); }  // modifiée entre-temps : la fiche est rouverte avec le texte actuel
  };
}

// ---------- Dossiers saisis à la main ----------
/** Nouveau dossier (x null) ou modification d'un dossier saisi : régime, jour limite habituel, coordonnées. */
function fenetreDossierSaisi(x, apres = null) {
  const co = x?.coordonnees || {};
  const regimes = { "": "Choisir…", ...(T.d?.regimes_saisis || { CA3: "CA3 mensuelle", CA3T: "CA3 trimestrielle", RSI: "Réel simplifié (acomptes + CA12)", aucun: "Rien à déclarer" }) };
  const f = fenetre({ titre: x ? `Modifier · ${echap(x.nom)}` : "Nouveau dossier", sous: "Dossier suivi sans ComptaZap", classe: "moyenne",
    corps: `<div class="grille2">
        ${champ("nom", "Nom du dossier", saisie("nom", x?.nom || "", 'maxlength="200"'))}
        ${champ("siren", "SIREN", saisie("siren", x?.siren || "", `inputmode="numeric" maxlength="11" ${x ? "readonly" : ""}`))}
        ${champ("regime", "Régime de TVA", liste("regime", regimes, x?.regime_code || ""))}
        ${champ("jour", "Jour limite habituel", saisie("jour", x?.jour ?? "", 'type="number" min="1" max="31" placeholder="24"'),
          "Le jour de dépôt du dossier (15 à 24 selon le SIREN et le lieu). Les déclarations passées importées le remplacent.")}
        ${champ("activite", "Activité", saisie("activite", x?.activite || "", 'maxlength="200"'))}
        ${champ("contact", "Contact", saisie("contact", co.contact || "", 'maxlength="200"'))}
        ${champ("email", "E-mail", saisie("email", co.email || "", 'type="email" maxlength="200"'))}
        ${champ("telephone", "Téléphone", saisie("telephone", co.telephone || "", 'maxlength="200"'))}
        ${champ("lien", "Lien vers le dossier (logiciel comptable)", saisie("lien", co.lien || "", 'placeholder="https://…" maxlength="500"'))}</div>`,
    pied: `${x ? '<button class="btn fantome danger" data-a="retirer">Retirer le dossier</button><span class="espace"></span>' : ""}
      <button class="btn" data-a="annuler">Annuler</button><button class="btn principal" data-a="ok">${x ? "Enregistrer" : "Ajouter"}</button>` });
  $('[data-a="annuler"]', f).onclick = () => f.fermer();
  $('[data-a="ok"]', f).onclick = async () => {
    try {
      const r = await api("POST", "/api/tva/dossier", { ...valeurs(f), modification: !!x });
      toast(r.nouveau ? "Dossier ajouté." : "Dossier enregistré."); f.fermer();
      if (S.page === "tva") { await chargerTva(); remplirTva(true); }
      apres?.();
    } catch (e) { if (e.champs) erreursChamps(f, e.champs); else signalerErreur(e); }
  };
  $('[data-a="retirer"]', f)?.addEventListener("click", async () => {
    if (!await confirmer({ titre: `Retirer ${echap(x.nom)} ?`, texte: "Le dossier n'apparaîtra plus dans le suivi. Son historique et ses notes sont gardés.", oui: "Retirer", danger: true })) return;
    try { await api("POST", "/api/tva/dossier/retirer", { siren: x.siren }); toast("Dossier retiré."); f.fermer(); await chargerTva(); remplirTva(true); apres?.(); }
    catch (e) { signalerErreur(e); }
  });
}

// ---------- Import d'un fichier (CSV, ou cellules copiées depuis Excel) : aperçu, puis import ----------
const MODELES_FICHIER = {
  dossiers: {
    titre: "Fichier de dossiers", colonnes: [["SIREN", "obligatoire, 9 chiffres (un SIRET marche aussi)"], ["Dossier", "obligatoire, nom du client"],
      ["Régime TVA", "obligatoire : CA3 (mensuelle), CA3 trimestrielle, réel simplifié (RSI, CA12) ou franchise"], ["Jour limite", "jour de dépôt habituel, 1 à 31"],
      ["Activité", ""], ["Suivi par", "identifiant ou prénom d'un compte de l'équipe"], ["Contact", ""], ["E-mail", ""], ["Téléphone", ""], ["Lien", "adresse du dossier dans le logiciel comptable"]],
    exemple: "SIREN;Dossier;Régime TVA;Jour limite;Activité;Suivi par;Contact;E-mail;Téléphone;Lien\n000000018;BOULANGERIE EXEMPLE;CA3;19;Boulangerie;;Paul Exemple;contact@boulangerie-exemple.test;01 00 00 00 01;\n000000026;STUDIO EXEMPLE;CA3 trimestrielle;24;Studio graphique;;;;;\n000000034;FLEURISTE EXEMPLE;Réel simplifié;;Fleuriste;;;;;\n",
  },
  declarations: {
    titre: "Fichier de déclarations passées", colonnes: [["SIREN", "obligatoire"], ["Formulaire", "obligatoire : CA3 (3310-CA3), 3514 (acompte) ou CA12 (3517)"],
      ["Début de période", "jj/mm/aaaa"], ["Fin de période", "obligatoire pour une CA3"], ["Date limite", "elle fixe le jour habituel du dossier"],
      ["Date de dépôt", "obligatoire"], ["Montant", ""], ["Crédit", "oui si crédit de TVA"]],
    exemple: "SIREN;Formulaire;Début de période;Fin de période;Date limite;Date de dépôt;Montant;Crédit\n000000018;CA3;01/09/2026;30/09/2026;19/10/2026;15/10/2026;1250;\n000000018;CA3;01/08/2026;31/08/2026;19/09/2026;12/09/2026;980;\n000000034;3514;;;15/07/2026;10/07/2026;420;\n",
  },
};

function fenetreFichier(type, apres = null) {
  const m = MODELES_FICHIER[type];
  const f = fenetre({ titre: m.titre, sous: "Fichier CSV (Excel : « Enregistrer sous › CSV »), ou cellules copiées depuis Excel puis collées ici", classe: "large",
    corps: `<div class="aide">Une ligne d'en-têtes, puis une ligne par ${type === "dossiers" ? "dossier" : "déclaration"}. Colonnes reconnues (dans n'importe quel ordre) :</div>
      <ul class="colonnes-fichier">${m.colonnes.map(([c, a]) => `<li><b>${echap(c)}</b>${a ? ` : ${echap(a)}` : ""}</li>`).join("")}</ul>
      <div class="ligne-boutons"><button class="btn" data-a="choisir">${icone("dossier")} Choisir le fichier</button>
        <button class="btn fantome" data-a="modele">${icone("telecharger")} Télécharger le modèle</button></div>
      ${zoneTexte("texte", "", 'rows="6" placeholder="… ou collez ici les cellules copiées depuis Excel (avec la ligne d\'en-têtes)"')}
      <div class="rapport-fichier"></div>
      <input type="file" accept=".csv,.txt,.tsv,text/csv,text/plain" class="cache" name="fichier">`,
    pied: '<button class="btn" data-a="annuler">Fermer</button><button class="btn" data-a="apercu">Aperçu</button><button class="btn principal" data-a="importer" disabled>Importer</button>' });
  const texte = $('[name="texte"]', f), rapport = $(".rapport-fichier", f), importer = $('[data-a="importer"]', f);
  const fichier = $('[name="fichier"]', f);
  $('[data-a="annuler"]', f).onclick = () => f.fermer();
  $('[data-a="choisir"]', f).onclick = () => fichier.click();
  $('[data-a="modele"]', f).onclick = () => {
    const a = el("<a></a>"); a.href = URL.createObjectURL(new Blob(["﻿" + m.exemple], { type: "text/csv;charset=utf-8" }));
    a.download = `modele-${type}.csv`; document.body.append(a); a.click(); a.remove();
  };
  fichier.onchange = async () => {
    const x = fichier.files[0]; if (!x) return;
    const octets = new Uint8Array(await x.arrayBuffer());
    // Excel enregistre souvent ses CSV en Windows-1252 : relu ainsi s'il n'est pas en UTF-8
    try { texte.value = new TextDecoder("utf-8", { fatal: true }).decode(octets); } catch { texte.value = new TextDecoder("windows-1252").decode(octets); }
    fichier.value = ""; envoyer(false);
  };
  texte.oninput = () => { importer.disabled = true; rapport.innerHTML = ""; };
  const envoyer = async (appliquer) => {
    if (!texte.value.trim()) return toast("Choisissez un fichier ou collez un tableau.", { erreur: true });
    try {
      const r = await api("POST", "/api/tva/fichier", { type, texte: texte.value, appliquer });
      const liste = (t, cls) => (t.length ? `<ul class="${cls}">${t.slice(0, 30).map((x) => `<li>Ligne ${x.ligne} : ${echap(x.message)}</li>`).join("")}${t.length > 30 ? `<li>… et ${t.length - 30} autres</li>` : ""}</ul>` : "");
      rapport.innerHTML = `<div class="${r.retenues ? "bandeau" : "alerte"}">${r.applique ? "<b>Importé</b> : " : "<b>Aperçu</b> : "}
          ${pluriel(r.retenues, "ligne retenue", "lignes retenues")} (${r.nouveaux} nouvelle${r.nouveaux > 1 ? "s" : ""}, ${r.mis_a_jour} mise${r.mis_a_jour > 1 ? "s" : ""} à jour)
          ${r.erreurs.length ? `, ${pluriel(r.erreurs.length, "ligne refusée", "lignes refusées")}` : ""}.
          ${r.ignorees.length ? `<br><span class="doux">Colonnes ignorées : ${r.ignorees.map(echap).join(", ")}</span>` : ""}</div>
        ${liste(r.erreurs, "erreurs-fichier")}${liste(r.avertissements, "avertissements-fichier")}`;
      importer.disabled = r.applique || !r.retenues;
      if (r.applique) {
        toast(`${m.titre} importé.`);
        if (S.page === "tva") { await chargerTva(); remplirTva(true); }
        apres?.();
      }
    } catch (e) { rapport.innerHTML = `<div class="alerte">${echap(e.message)}</div>`; importer.disabled = true; }
  };
  $('[data-a="apercu"]', f).onclick = () => envoyer(false);
  importer.onclick = () => envoyer(true);
  return f;
}

// ---------- Import depuis ComptaZap : le navigateur lit les bases du PC (rien d'installé), le site ne reçoit que l'utile ----------
const DOSSIER_COMPTAZAP = "%APPDATA%\\comptazap\\data";
let SQLJS = null;
function chargerSqlJs() {
  SQLJS ??= new Promise((ok, ko) => {
    const sc = document.createElement("script");
    sc.src = "/vendor/sqljs/sql-wasm.js";
    sc.onload = () => window.initSqlJs({ locateFile: (f) => "/vendor/sqljs/" + f }).then(ok, ko);
    sc.onerror = () => ko(new Error("Lecteur de bases introuvable sur le site."));
    document.head.append(sc);
  });
  return SQLJS;
}

/** Base SQLite + son journal (-wal : modifications récentes de ComptaZap pas encore recopiées) -> base complète. */
function appliquerWal(base, wal) {
  if (!wal || wal.length < 32) return base;
  const v = new DataView(wal.buffer, wal.byteOffset, wal.byteLength);
  const magie = v.getUint32(0);
  if (magie !== 0x377f0682 && magie !== 0x377f0683) return base;
  const taille = v.getUint32(8), sel1 = v.getUint32(16), sel2 = v.getUint32(20);
  const pages = new Map();
  let attente = new Map(), total = Math.ceil(base.length / taille);
  for (let o = 32; o + 24 + taille <= wal.length; o += 24 + taille) {
    if (v.getUint32(o + 8) !== sel1 || v.getUint32(o + 12) !== sel2) break;  // fin du cycle courant du journal
    attente.set(v.getUint32(o), wal.subarray(o + 24, o + 24 + taille));
    const apres = v.getUint32(o + 4);
    if (apres) { for (const [n, pg] of attente) pages.set(n, pg); attente = new Map(); total = apres; }  // transaction validée
  }
  const sortie = new Uint8Array(total * taille);
  sortie.set(base.subarray(0, Math.min(base.length, sortie.length)));
  for (const [n, pg] of pages) if (n <= total) sortie.set(pg, (n - 1) * taille);
  sortie[18] = 1; sortie[19] = 1;  // la copie se lit seule (plus en mode journal)
  new DataView(sortie.buffer).setUint32(28, total);
  return sortie;
}

/** Fichiers choisis (fiscal.db, clients.db et leurs -wal) -> données du suivi. */
async function lireComptaZap(fichiers) {
  const utiles = ["fiscal.db", "fiscal.db-wal", "clients.db", "clients.db-wal"], par = {};
  for (const f of fichiers) {
    const n = f.name.toLowerCase(), chemin = (f.webkitRelativePath || f.name).toLowerCase().replace(/\\/g, "/");
    if (!utiles.includes(n)) continue;
    // Dossier choisi en entier : la base du sous-dossier « data » l'emporte sur une copie rangée ailleurs
    if (!par[n] || chemin.endsWith("data/" + n)) par[n] = f;
  }
  for (const n of ["fiscal.db", "clients.db"]) if (!par[n]) throw new Error(`« ${n} » introuvable : choisissez le dossier ${DOSSIER_COMPTAZAP} (ou ces fichiers).`);
  const SQL = await chargerSqlJs();
  const octets = async (n) => (par[n] ? new Uint8Array(await par[n].arrayBuffer()) : null);
  const ouvrir = async (n) => new SQL.Database(appliquerWal(await octets(n), await octets(n + "-wal")));
  const fiscal = await ouvrir("fiscal.db"), clients = await ouvrir("clients.db");
  const lignes = (db, sql) => {
    try { const r = db.exec(sql)[0]; return r ? r.values.map((v) => Object.fromEntries(r.columns.map((c, i) => [c, v[i]]))) : []; }
    catch { return []; }  // table absente dans cette version de ComptaZap
  };
  const d = {
    obligations: lignes(clients, "SELECT o.siren, c.client_name AS nom, o.rof, o.regime, o.date_creation, o.activite FROM client_tva_obligations o "
      + "JOIN clients c ON c.siren = o.siren WHERE c.sync_excluded_at IS NULL"),
    declarations: lignes(fiscal, "SELECT siren, rof, client_name, periode_debut, periode_fin, regime, type_depot, mode_transmission, date_depot, "
      + "date_limite_depot, montant, is_credit, numero_formulaire FROM tva_declarations"),
    paiements: lignes(fiscal, "SELECT siren, dette_reference, dette_date_limite, dette_montant_du, paiement_date, paiement_montant, solde FROM tva_paiements"),
    forces: lignes(fiscal, "SELECT siren, regime FROM tva_regime_overrides"),
    ignores: lignes(fiscal, "SELECT siren, periode FROM tva_rappel_overrides"),
    maj_comptazap: (lignes(fiscal, "SELECT MAX(synced_at) AS m FROM tva_declarations")[0] || {}).m || "",
  };
  fiscal.close(); clients.close();
  return d;
}

// Import : Chrome interdit de mémoriser un dossier d'AppData (« fichiers système ») ; on passe donc par le sélecteur classique,
// ouvert directement par « Importer depuis ComptaZap » après le premier import (Windows rouvre le dernier dossier choisi).
const CLE_CZ_DEJA = "suivi-tva-cz-deja-importe";
const czDejaImporte = () => { try { return localStorage.getItem(CLE_CZ_DEJA) === "1"; } catch { return false; } };
const noterCzImporte = () => { try { localStorage.setItem(CLE_CZ_DEJA, "1"); } catch { /* navigation privée */ } };

async function envoyerCz(fichiers, etat = () => {}) {
  etat("Lecture des bases de ComptaZap…");
  const d = await lireComptaZap(fichiers);
  etat(`Envoi : ${d.obligations.length} dossiers, ${d.declarations.length} déclarations…`);
  const r = await api("POST", "/api/tva/import", d).catch(async (e) => {
    if (e.action !== "confirmer_import") throw e;
    if (!await confirmer({ titre: "Import incomplet ?", texte: echap(e.message), oui: "Remplacer quand même", danger: true })) throw e;
    return api("POST", "/api/tva/import", { ...d, confirme: true });
  });
  noterCzImporte();
  toast(`ComptaZap importé : ${r.dossiers} dossiers, ${r.declarations} déclarations.`, { duree: 4500 });
  if (S.page === "tva") { await chargerTva(); remplirTva(true); }
  if (S.page === "parametres" && S.ongletParametres === "sources") rendre();
}

/** « Importer depuis ComptaZap » : après le premier import, ouvre tout de suite le choix du dossier (sinon la fenêtre d'explications). */
function importerComptaZap() {
  if (!czDejaImporte()) return fenetreImportCz();
  let champ = $("#cz-direct");
  if (!champ) {
    champ = el('<input type="file" webkitdirectory class="cache" id="cz-direct">');
    document.body.append(champ);
    champ.onchange = () => {
      const fichiers = [...champ.files]; champ.value = "";
      if (fichiers.length) importerAvecSuivi(fichiers);
    };
  }
  champ.click();  // tout de suite, sans attente : sinon le navigateur bloque l'ouverture
}

/** Import des fichiers choisis ; plus de 10 secondes : la fenêtre d'import s'ouvre pour montrer où on en est. */
async function importerAvecSuivi(fichiers) {
  const b = $('[data-a="importer"]'); if (b) b.disabled = true;
  let fen = null, texte = "Lecture des bases de ComptaZap…";
  const montrer = (t) => { texte = t; const z = fen && $(".etat-import", fen); if (z) z.textContent = t; };
  const minuteur = setTimeout(() => { fen = fenetreImportCz(); montrer(texte); }, 10000);
  try { await envoyerCz(fichiers, montrer); fen?.fermer(); } catch (e) { montrer(""); signalerErreur(e); }
  clearTimeout(minuteur);
  if (b) b.disabled = false;
}

function fenetreImportCz() {
  const f = fenetre({ titre: "Importer depuis ComptaZap", sous: "Les bases de ComptaZap sont lues ici, dans le navigateur : rien n'est installé", classe: "moyenne",
    corps: `<ol class="etapes-action">
        <li>« Choisir le dossier », puis dans la fenêtre Windows, collez dans la barre d'adresse : <code>${DOSSIER_COMPTAZAP}</code> et Entrée.</li>
        <li>Cliquez « Sélectionner un dossier » (et « Importer » si le navigateur le demande) : l'outil trouve tout seul les bases utiles.</li>
        <li>Les fois suivantes, « Importer depuis ComptaZap » ouvre directement ce choix, en principe déjà dans le bon dossier : « Sélectionner un dossier » suffit.</li></ol>
      <div class="ligne-boutons"><button class="btn principal" data-a="dossier">${icone("dossier")} Choisir le dossier</button>
        <button class="btn" data-a="copier">${icone("copier")} Copier l'adresse du dossier</button></div>
      <details class="avance"><summary>Si le navigateur refuse le dossier</summary>
        <div class="aide">Choisir les fichiers à la place : <b>fiscal.db</b>, <b>clients.db</b> et leurs <b>-wal</b> (Ctrl + clic), puis « Ouvrir ».</div>
        <div class="ligne-boutons"><button class="btn" data-a="choisir">Choisir les fichiers</button></div></details>
      <div class="aide">Pas de ComptaZap ? Utilisez un fichier de dossiers (Importer › Fichier de dossiers) ou la saisie.</div>
      <div class="aide etat-import"></div>
      <input type="file" webkitdirectory class="cache" name="dossier-bases">
      <input type="file" multiple class="cache" name="bases">` });
  const etat = $(".etat-import", f), bouton = $('[data-a="dossier"]', f);
  $('[data-a="copier"]', f).onclick = () => copierTexte(DOSSIER_COMPTAZAP, "Adresse copiée : collez-la dans la fenêtre du navigateur.");
  bouton.onclick = () => $('[name="dossier-bases"]', f).click();
  $('[data-a="choisir"]', f).onclick = () => $('[name="bases"]', f).click();
  for (const nom of ["dossier-bases", "bases"]) {
    const champFichiers = $(`[name="${nom}"]`, f);
    champFichiers.onchange = async () => {
      if (!champFichiers.files.length) return;
      bouton.disabled = true;
      try { await envoyerCz([...champFichiers.files], (t) => { etat.textContent = t; }); f.fermer(); }
      catch (e) { etat.textContent = ""; signalerErreur(e); }
      bouton.disabled = false; champFichiers.value = "";
    };
  }
  return f;
}
