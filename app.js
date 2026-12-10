// Mes tâches (type Mail) — interface. Aucune donnée n'est insérée en HTML brut (textContent seulement).
'use strict';

const API = 'api.php';
const etat = { taches: [], sections: {}, bots: {}, noriDefaut: true, graine: false, filtre: { vue: 'actives', bot: '', texte: '' }, ouverts: new Set(), enLigne: true };

const $ = (s) => document.querySelector(s);
function el(tag, attrs, ...enfants) {
  const n = document.createElement(tag);
  for (const [k, v] of Object.entries(attrs || {})) {
    if (v === null || v === undefined || v === false) continue;
    if (k === 'class') n.className = v;
    else if (k === 'text') n.textContent = v;
    else if (k.startsWith('on')) n.addEventListener(k.slice(2), v);
    else n.setAttribute(k, v === true ? '' : v);
  }
  for (const e of enfants.flat()) if (e !== null && e !== undefined && e !== false) n.append(e);
  return n;
}

function normaliser(s) {
  return (s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, ' ');
}
function suggerer(texte) {
  const n = ' ' + normaliser(texte) + ' ';
  return Object.keys(etat.bots).filter((b) => etat.bots[b].some((m) => n.includes(' ' + m + ' ')));
}

function linkifier(texte) {
  const frag = document.createDocumentFragment();
  for (const morceau of texte.split(/(https?:\/\/[^\s]+)/)) {
    if (/^https?:\/\//.test(morceau)) {
      const m = morceau.match(/^(.*?)([.,;)»]*)$/);
      frag.append(el('a', { href: m[1], target: '_blank', rel: 'noopener noreferrer', text: m[1] }), m[2]);
    } else if (morceau) {
      frag.append(morceau);
    }
  }
  return frag;
}

function heure(iso) {
  if (!iso) return '';
  const d = new Date(iso);
  if (isNaN(d)) return iso;
  return d.toLocaleString('fr-BE', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit', timeZone: 'Europe/Brussels' });
}

// <input type=date> donne aaaa-mm-jj ; on garde jj/mm/aaaa comme dans les données existantes.
function dateFr(v) {
  const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(v || '');
  return m ? m[3] + '/' + m[2] + '/' + m[1] : '';
}

function annoncer(msg) { $('#etat').textContent = msg; }
function alerte(msg) { const a = $('#alerte'); a.textContent = msg || ''; a.hidden = !msg; }

async function appeler(action, corps) {
  const r = await fetch(API + '?action=' + action, {
    method: corps ? 'POST' : 'GET',
    headers: corps ? { 'Content-Type': 'application/json', 'X-Taches-App': '1' } : {},
    body: corps ? JSON.stringify(corps) : undefined,
    cache: 'no-store',
  });
  const d = await r.json().catch(() => ({ erreur: 'Réponse illisible du serveur.' }));
  if (!r.ok || d.erreur) throw new Error(d.erreur || ('Erreur ' + r.status));
  return d;
}

async function charger() {
  try {
    const d = await appeler('liste');
    etat.taches = d.taches; etat.sections = d.sections; etat.bots = d.bots; etat.noriDefaut = d.nori_par_defaut; etat.graine = !!d.graine_disponible;
    etat.enLigne = true;
    try { localStorage.setItem('taches-mail-cache', JSON.stringify(d)); } catch (e) { /* stockage plein : sans gravité */ }
    if (!d.ecriture_ok) alerte('Le dossier data/ n’est pas inscriptible : rien ne pourra être enregistré.');
  } catch (e) {
    const c = localStorage.getItem('taches-mail-cache');
    if (!c) { alerte('Impossible de charger les tâches : ' + e.message); return; }
    const d = JSON.parse(c);
    etat.taches = d.taches; etat.sections = d.sections; etat.bots = d.bots; etat.noriDefaut = d.nori_par_defaut;
    etat.enLigne = false;
  }
  $('#hors-ligne').hidden = etat.enLigne;
  document.body.classList.toggle('hors-ligne', !etat.enLigne);
  preparerFormulaire();
  preparerFiltres();
  afficher();
}

function majTache(t) {
  const i = etat.taches.findIndex((x) => x.id === t.id);
  if (i >= 0) etat.taches[i] = t; else etat.taches.push(t);
  try {
    const c = JSON.parse(localStorage.getItem('taches-mail-cache') || 'null');
    if (c) { c.taches = etat.taches; localStorage.setItem('taches-mail-cache', JSON.stringify(c)); }
  } catch (e) { /* rien */ }
}

async function enregistrer(t, changement, messageOk) {
  if (!etat.enLigne) { alerte('Hors ligne : ce changement n’a pas été enregistré.'); return null; }
  try {
    const d = await appeler('modifier', Object.assign({ id: t.id }, changement));
    majTache(d.tache);
    alerte('');
    annoncer(messageOk + ' (' + heure(d.tache.modifie) + ')');
    return d.tache;
  } catch (e) {
    alerte('Non enregistré : ' + e.message);
    return null;
  }
}

// ---------- Filtres ----------
function compter(vue) {
  return etat.taches.filter((t) => (vue === 'terminees' ? t.terminee : !t.terminee && (vue === 'actives' || t.section === vue))).length;
}
function preparerFiltres() {
  const g = $('#filtre-sections');
  g.replaceChildren();
  const vues = [['actives', 'Toutes']].concat(Object.entries(etat.sections)).concat([['terminees', 'Terminées (archives)']]);
  for (const [cle, lib] of vues) {
    const r = cle === 'actives' ? 'tout' : cle;
    g.append(el('button', {
      type: 'button', class: 'bouton filtre r-' + r, 'aria-pressed': String(etat.filtre.vue === cle), 'data-vue': cle,
      onclick: () => { etat.filtre.vue = cle; preparerFiltres(); afficher(); },
    }, cle in etat.sections ? el('span', { class: 'pastille', 'aria-hidden': 'true' }) : null,
       lib + ' ', el('span', { class: 'compte', text: '(' + compter(cle) + ')' })));
  }
  const s = $('#filtre-bot');
  if (s.options.length === 1) {
    for (const b of Object.keys(etat.bots)) s.append(el('option', { value: b, text: b }));
  }
}

function visibles() {
  const f = etat.filtre;
  const q = normaliser(f.texte).trim();
  const ordre = Object.keys(etat.sections);
  return etat.taches
    .filter((t) => (f.vue === 'terminees' ? t.terminee : !t.terminee && (f.vue === 'actives' || t.section === f.vue)))
    .filter((t) => !f.bot || (t.concerne || []).includes(f.bot))
    .filter((t) => !q || normaliser([t.titre, t.objet, t.message, t.note, t.liste].join(' ')).includes(q))
    .sort((a, b) => f.vue === 'terminees' ? String(b.terminee_le).localeCompare(String(a.terminee_le)) : ordre.indexOf(a.section) - ordre.indexOf(b.section));
}

// ---------- Cases des bots ----------
function grilleBots(prefixe, coches, suggeres, onchange) {
  const grille = el('div', { class: 'bots-grille' });
  Object.keys(etat.bots).forEach((b, i) => {
    const id = prefixe + '-bot-' + i;
    const cb = el('input', { type: 'checkbox', id, value: b, checked: coches.includes(b), onchange });
    const lab = el('label', { for: id }, b, suggeres.includes(b) ? el('span', { class: 'suggere', text: ' · suggéré' }) : null);
    grille.append(el('p', { class: 'case' }, cb, lab));
  });
  return grille;
}

// ---------- Une tâche = un mail ----------
function carte(t, niveau) {
  niveau = niveau || 3;
  const sectionLib = etat.sections[t.section] || t.section;
  const idT = 'titre-' + t.id;
  const ouvert = etat.ouverts.has(t.id);

  const caseFaite = el('input', { type: 'checkbox', id: 'fait-' + t.id, checked: !!t.terminee });
  caseFaite.addEventListener('change', async () => {
    const v = caseFaite.checked;
    const r = await enregistrer(t, { terminee: v }, v ? '« ' + t.titre + ' » est terminée et archivée. Retrouvez-la dans « Terminées ».' : '« ' + t.titre + ' » est rouverte.');
    if (!r) { caseFaite.checked = !v; return; }
    preparerFiltres(); afficher();
    $('#liste').focus();
  });

  const meta = el('div', { class: 'mail-meta' },
    el('span', { class: 'rub', text: sectionLib }),
    t.liste ? el('span', { text: t.liste }) : null,
    el('span', { text: t.echeance ? 'Échéance : ' + t.echeance : 'Sans date' }),
    t.terminee ? el('span', { class: 'etiquette-fait', text: '✓ Terminée le ' + heure(t.terminee_le) }) : null,
    t.prevenir_nori ? el('span', { text: 'Nori prévenu' }) : null,
  );

  const concerne = (t.concerne || []);
  const lignes = [
    el('p', { class: 'mail-ligne' }, el('strong', { text: 'Objet : ' }), t.objet ? t.objet.charAt(0).toUpperCase() + t.objet.slice(1) : el('span', { class: 'vide', text: 'à préciser' })),
    el('p', { class: 'mail-ligne' }, el('strong', { text: 'Concerne : ' }), concerne.length ? concerne.join(', ') : el('span', { class: 'vide', text: 'aucun bot' })),
  ];
  if (t.note) lignes.push(el('p', { class: 'ma-note' }, el('strong', { text: 'Ma note : ' }), t.note));

  // Corps du message (fermé par défaut)
  const resume = el('summary', { text: ouvert ? '▾ Fermer le message' : '▸ Ouvrir le message' });
  const corps = el('details', { class: 'corps', open: ouvert }, resume);
  corps.addEventListener('toggle', () => {
    resume.textContent = corps.open ? '▾ Fermer le message' : '▸ Ouvrir le message';
    if (corps.open) etat.ouverts.add(t.id); else etat.ouverts.delete(t.id);
  });

  const contenu = el('div', { class: 'corps-contenu' });
  const paras = (t.message || '').split('\n').filter((x) => x.trim());
  if (paras.length) paras.forEach((p) => contenu.append(el('p', {}, linkifier(p))));
  else contenu.append(el('p', { class: 'vide', text: 'Pas de message.' }));
  contenu.append(el('p', { class: 'petit', text: 'Créée le ' + t.cree + (t.rappel ? ' · rappel Rappels : ' + t.rappel : '') + (t.modifie ? ' · modifiée ' + (t.modifie.includes('T') ? 'le ' + heure(t.modifie) : 'le ' + t.modifie) : '') }));

  // Note personnelle
  const zone = el('textarea', { id: 'note-' + t.id, rows: '4' });
  zone.value = t.note || '';
  const info = el('span', { class: 'enregistre', 'aria-live': 'polite', text: t.note_modifiee ? 'Enregistrée le ' + heure(t.note_modifiee) : '' });
  const sauver = async () => {
    const r = await enregistrer(t, { note: zone.value }, 'Note enregistrée pour « ' + t.titre + ' »');
    if (r) { info.textContent = 'Enregistrée le ' + heure(r.note_modifiee); afficherCarte(r, zone.id); }
  };
  zone.addEventListener('keydown', (e) => { if (e.key === 'Enter' && (e.metaKey || e.ctrlKey)) { e.preventDefault(); sauver(); } });
  contenu.append(el('div', { class: 'note-bloc' },
    el('label', { for: zone.id, text: 'Ma note personnelle' }), zone,
    el('div', { class: 'actions' }, el('button', { type: 'button', class: 'bouton bouton-principal', onclick: sauver, text: 'Enregistrer la note' }), info),
  ));

  // Bots concernés (modifiables, enregistrés à chaque clic)
  const fs = el('fieldset', { class: 'bots' }, el('legend', { text: 'Bots en copie' }));
  const grille = grilleBots('c-' + t.id, concerne, t.suggeres || [], async (e) => {
    const coches = [...grille.querySelectorAll('input:checked')].map((x) => x.value);
    const r = await enregistrer(t, { concerne: coches }, 'Bots enregistrés pour « ' + t.titre + ' »');
    if (r) afficherCarte(r, e.target.id); else e.target.checked = !e.target.checked;
  });
  fs.append(grille);
  contenu.append(fs);

  // Prévenir Nori + rangement
  const nori = el('input', { type: 'checkbox', id: 'nori-' + t.id, checked: !!t.prevenir_nori });
  nori.addEventListener('change', async () => {
    const r = await enregistrer(t, { prevenir_nori: nori.checked }, nori.checked ? 'Nori sera prévenu' : 'Nori ne sera plus prévenu');
    if (r) afficherCarte(r, nori.id); else nori.checked = !nori.checked;
  });
  contenu.append(el('p', { class: 'case' }, nori, el('label', { for: nori.id, text: 'Prévenir Nori · Coordination quand cette tâche est cochée ou annotée' })));

  const sel = el('select', { id: 'sec-' + t.id });
  for (const [k, v] of Object.entries(etat.sections)) sel.append(el('option', { value: k, text: v, selected: k === t.section }));
  sel.addEventListener('change', async () => {
    const r = await enregistrer(t, { section: sel.value }, '« ' + t.titre + ' » rangée dans ' + etat.sections[sel.value]);
    if (r) { preparerFiltres(); afficher(); }
  });
  contenu.append(el('p', { class: 'champ' }, el('label', { for: sel.id, text: 'Ranger dans' }), sel));

  corps.append(contenu);

  return el('li', { class: 'mail r-' + t.section + (t.terminee ? ' est-terminee' : ''), id: 'mail-' + t.id, 'data-niveau': String(niveau) },
    el('article', { 'aria-labelledby': idT },
      meta,
      el('div', { class: 'mail-tete' },
        el('h' + niveau, { class: 'mail-titre', id: idT, text: t.titre }),
        el('p', { class: 'case case-terminee' }, caseFaite, el('label', { for: caseFaite.id, text: 'Terminée' })),
      ),
      lignes,
      corps,
    ));
}

function afficherCarte(t, focusId) {
  const ancien = document.getElementById('mail-' + t.id);
  if (!ancien) return;
  ancien.replaceWith(carte(t, Number(ancien.dataset.niveau) || 3));
  if (focusId) { const f = document.getElementById(focusId); if (f) f.focus(); }
}

function afficher() {
  const ul = $('#liste');
  const liste = visibles();
  const libVue = etat.filtre.vue === 'actives' ? 'Toutes les tâches à faire' : etat.filtre.vue === 'terminees' ? 'Tâches terminées (archives)' : etat.sections[etat.filtre.vue];
  $('#titre-liste').textContent = libVue + ' (' + liste.length + ')';
  if (etat.filtre.vue === 'actives') {
    // Une rubrique après l'autre (Urgentes, En attente, À faire sans date, Plus tard, À classer), chacune avec son intertitre h3.
    const blocs = [];
    for (const [cle, lib] of Object.entries(etat.sections)) {
      const lot = liste.filter((t) => t.section === cle);
      if (!lot.length) continue;
      blocs.push(el('h3', { class: 'intertitre r-' + cle }, el('span', { class: 'pastille', 'aria-hidden': 'true' }), lib + ' (' + lot.length + ')'));
      blocs.push(el('ul', { class: 'liste' }, lot.map((t) => carte(t, 4))));
    }
    ul.replaceChildren(...blocs);
  } else {
    ul.replaceChildren(el('ul', { class: 'liste' }, liste.map((t) => carte(t, 3))));
  }
  if (!liste.length) {
    ul.replaceChildren(el('p', { class: 'vide', text: etat.taches.length ? 'Aucune tâche ici.' : 'Aucune tâche pour l’instant. Ajoutez-en une, ou importez les 38 tâches de Rappels en bas de la page.' }));
  }
  // Retouche 3 : le bouton d'import se cache dès que les 38 tâches de Rappels sont là.
  const importees = etat.taches.filter((t) => String(t.id).startsWith('rap-20261120-')).length;
  $('#bloc-import').hidden = !etat.graine || importees >= 38;
}

// ---------- Nouvelle tâche ----------
let touches = new Set();
function preparerFormulaire() {
  const sel = $('#n-section');
  if (!sel.options.length) for (const [k, v] of Object.entries(etat.sections)) sel.append(el('option', { value: k, text: v, selected: k === 'sansdate' }));
  $('#n-nori').checked = !!etat.noriDefaut;
  dessinerBotsNouveau();
}
function dessinerBotsNouveau() {
  const fs = $('#n-bots');
  const avant = [...fs.querySelectorAll('input')].reduce((o, x) => (o[x.value] = x.checked, o), {});
  const sugg = suggerer([$('#n-titre').value, $('#n-objet').value, $('#n-message').value].join(' '));
  const coches = Object.keys(etat.bots).filter((b) => (touches.has(b) ? avant[b] : sugg.includes(b)));
  fs.querySelector('.bots-grille')?.remove();
  fs.append(grilleBots('n', coches, sugg, (e) => touches.add(e.target.value)));
}

document.addEventListener('DOMContentLoaded', () => {
  let minuterie;
  for (const id of ['#n-titre', '#n-objet', '#n-message']) {
    $(id).addEventListener('input', () => { clearTimeout(minuterie); minuterie = setTimeout(dessinerBotsNouveau, 400); });
  }
  $('#form-ajout').addEventListener('submit', async (e) => {
    e.preventDefault();
    const titre = $('#n-titre').value.trim();
    if (!titre) { alerte('Le titre est obligatoire.'); $('#n-titre').focus(); return; }
    if (!etat.enLigne) { alerte('Hors ligne : la tâche n’a pas été ajoutée.'); return; }
    try {
      const d = await appeler('ajouter', {
        titre, objet: $('#n-objet').value, message: $('#n-message').value, section: $('#n-section').value,
        liste: $('#n-liste').value, echeance: dateFr($('#n-echeance').value),
        concerne: [...document.querySelectorAll('#n-bots input:checked')].map((x) => x.value),
        prevenir_nori: $('#n-nori').checked,
      });
      majTache(d.tache);
      e.target.reset(); touches = new Set(); preparerFormulaire();
      alerte('');
      etat.filtre.vue = d.tache.section; preparerFiltres(); afficher();
      annoncer('Tâche ajoutée : « ' + d.tache.titre + ' ».');
      document.getElementById('mail-' + d.tache.id)?.scrollIntoView({ block: 'center' });
    } catch (err) { alerte('Non ajoutée : ' + err.message); }
  });

  $('#filtre-bot').addEventListener('change', (e) => { etat.filtre.bot = e.target.value; afficher(); });
  $('#filtre-texte').addEventListener('input', (e) => { etat.filtre.texte = e.target.value; afficher(); });

  $('#importer').addEventListener('click', async () => {
    if (!etat.enLigne) { alerte('Hors ligne : import impossible.'); return; }
    try {
      const d = await appeler('importer', {});
      annoncer(d.ajoutees ? d.ajoutees + ' tâches importées depuis Rappels (20/11).' : 'Rien à importer : toutes ces tâches sont déjà là.');
      await charger();
    } catch (err) { alerte('Import impossible : ' + err.message); }
  });

  window.addEventListener('online', charger);
  window.addEventListener('offline', () => { etat.enLigne = false; $('#hors-ligne').hidden = false; });

  if ('serviceWorker' in navigator) navigator.serviceWorker.register('sw.js').catch(() => {});
  charger();
});
