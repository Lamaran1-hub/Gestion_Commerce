// Comportements communs : confirmation, mots de passe, choix « Autre », saisie des montants, menu mobile.

const echapper = (t) => String(t ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
const jetonCsrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

/* ---------- Fenêtre de confirmation des actions sensibles ---------- */

let modaleConfirmation = null;
function creerModaleConfirmation() {
  const el = document.createElement('div');
  el.className = 'modal fade modal-confirmation';
  el.tabIndex = -1;
  el.setAttribute('aria-hidden', 'true');
  el.innerHTML = `
    <div class="modal-dialog modal-dialog-centered" style="max-width:440px">
      <div class="modal-content">
        <div class="modal-body text-center p-4">
          <div class="icone-confirmation"><i class="bi"></i></div>
          <h2 class="h5 fw-bold mb-2" id="confirmationTitre"></h2>
          <p class="text-doux mb-0" data-message></p>
        </div>
        <div class="modal-footer border-0 pt-0 px-4 pb-4 d-flex gap-2">
          <button type="button" class="btn btn-light flex-fill" data-bs-dismiss="modal">Non, annuler</button>
          <button type="button" class="btn flex-fill" data-oui></button>
        </div>
      </div>
    </div>`;
  el.setAttribute('aria-labelledby', 'confirmationTitre');
  document.body.appendChild(el);
  return el;
}

/**
 * Affiche la fenêtre de confirmation et renvoie une promesse : true si l'utilisateur confirme.
 * options : { message, titre, bouton, type: 'danger' | 'alerte' | 'primaire' }
 */
window.confirmer = function (options = {}) {
  modaleConfirmation ??= creerModaleConfirmation();
  const el = modaleConfirmation;
  const type = options.type || 'primaire';
  const icones = { danger: 'exclamation-octagon', alerte: 'exclamation-triangle', primaire: 'question-circle' };
  el.classList.remove('danger', 'alerte', 'primaire');
  el.classList.add(type);
  el.querySelector('.icone-confirmation i').className = 'bi bi-' + icones[type];
  el.querySelector('h2').textContent = options.titre || 'Confirmer cette action ?';
  el.querySelector('[data-message]').textContent = options.message || '';
  const oui = el.querySelector('[data-oui]');
  oui.textContent = options.bouton || 'Oui, confirmer';
  oui.className = 'btn flex-fill ' + (type === 'danger' ? 'btn-danger' : 'btn-primary');

  const modal = bootstrap.Modal.getOrCreateInstance(el);
  return new Promise((resoudre) => {
    let reponse = false;
    const surOui = () => { reponse = true; modal.hide(); };
    oui.addEventListener('click', surOui, { once: true });
    el.addEventListener('shown.bs.modal', () => oui.focus(), { once: true });
    el.addEventListener('hidden.bs.modal', () => { oui.removeEventListener('click', surOui); resoudre(reponse); }, { once: true });
    modal.show();
  });
};

// Déduit le titre, le bouton et la couleur de la fenêtre à partir du formulaire.
function optionsConfirmation(form) {
  const methode = (form.querySelector('input[name="_method"]')?.value || form.method || 'get').toUpperCase();
  const d = form.dataset;
  let message = d.confirmer;
  if (!message && methode === 'DELETE') message = 'Cet élément sera supprimé. Voulez-vous continuer ?';
  if (!message && (methode === 'PUT' || methode === 'PATCH')) message = 'Les modifications vont être enregistrées. Voulez-vous continuer ?';
  if (!message) return null;

  const texte = message.toLowerCase();
  let titre = 'Confirmer cette action ?', bouton = 'Oui, confirmer', type = 'primaire';
  if (methode === 'DELETE' || texte.startsWith('supprimer')) { titre = 'Confirmer la suppression'; bouton = 'Oui, supprimer'; type = 'danger'; }
  else if (texte.startsWith('annuler')) { titre = "Confirmer l'annulation"; bouton = 'Oui, annuler'; type = 'danger'; }
  else if (/désactiver|suspendre/.test(texte)) { titre = 'Confirmer la désactivation'; bouton = 'Oui, désactiver'; type = 'danger'; }
  else if (methode === 'PUT' || methode === 'PATCH') { titre = 'Confirmer la modification'; bouton = 'Oui, enregistrer'; }
  return { message, titre: d.confirmerTitre || titre, bouton: d.confirmerBouton || bouton, type: d.confirmerType || type };
}

// Toute suppression ou modification passe par la fenêtre de confirmation
// (sauf formulaire marqué data-sans-confirmation).
document.addEventListener('submit', (e) => {
  const form = e.target;
  if (!(form instanceof HTMLFormElement) || 'sansConfirmation' in form.dataset) return;
  if (form.dataset.confirme === '1') { form.dataset.confirme = ''; return; }
  const options = optionsConfirmation(form);
  if (!options) return;

  e.preventDefault();
  const bouton = e.submitter;
  window.confirmer(options).then((ok) => {
    if (!ok) return;
    form.dataset.confirme = '1';
    bouton && bouton.form === form ? form.requestSubmit(bouton) : form.requestSubmit();
  });
});

// Liens sensibles : <a href="…" data-confirmer="…">
document.addEventListener('click', (e) => {
  const lien = e.target.closest('a[data-confirmer]');
  if (!lien) return;
  e.preventDefault();
  window.confirmer({ message: lien.dataset.confirmer, titre: lien.dataset.confirmerTitre, bouton: lien.dataset.confirmerBouton, type: lien.dataset.confirmerType })
    .then((ok) => { if (ok) window.location.href = lien.href; });
});

/* ---------- Formulaires : erreurs à côté des champs, pas de double envoi ---------- */

// Les erreurs renvoyées par le serveur s'affichent sous chaque champ concerné, et le premier champ fautif est mis en vue
(() => {
  const erreurs = window.erreursFormulaire || {};
  let premier = null;
  Object.entries(erreurs).forEach(([cle, messages]) => {
    // « composants.0.quantite » → name="composants[0][quantite]"
    const nom = cle.split('.').map((p, i) => (i ? `[${p}]` : p)).join('');
    const champ = document.querySelector(`.contenu [name="${CSS.escape(nom)}"]:not([type=hidden]), .contenu [name="${CSS.escape(nom)}[]"]:not([type=hidden])`);
    if (!champ) return;
    premier ??= champ;
    if (champ.classList.contains('is-invalid')) return;   // déjà signalé par la page
    champ.classList.add('is-invalid');
    champ.setAttribute('aria-invalid', 'true');
    const message = document.createElement('div');
    message.className = 'invalid-feedback d-block';
    message.id = 'erreur-' + nom.replace(/\W+/g, '-');
    message.textContent = messages[0];
    champ.setAttribute('aria-describedby', [champ.getAttribute('aria-describedby'), message.id].filter(Boolean).join(' '));
    (champ.closest('.input-group, .form-check, .champ-mdp') || champ).insertAdjacentElement('afterend', message);
    champ.addEventListener('input', () => { champ.classList.remove('is-invalid'); message.remove(); }, { once: true });
  });
  premier ??= document.querySelector('.contenu .is-invalid');
  if (premier) {
    premier.scrollIntoView({ block: 'center' });
    premier.focus({ preventScroll: true });
  }
})();

// Un clic sur « Enregistrer » ne part qu'une fois : le bouton passe en « Envoi… » le temps que la page suivante arrive
document.addEventListener('submit', (e) => {
  const form = e.target;
  if (e.defaultPrevented || !(form instanceof HTMLFormElement) || 'sansBlocage' in form.dataset) return;
  if ((form.getAttribute('method') || 'get').toLowerCase() !== 'post' || form.target === '_blank') return;
  const bouton = e.submitter;
  if (!bouton || bouton.matches('.dropdown-item')) return;
  // Après l'envoi (le nom et la valeur du bouton sont déjà partis avec le formulaire)
  setTimeout(() => {
    bouton.disabled = true;
    bouton.dataset.texte = bouton.innerHTML;
    bouton.innerHTML = '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Envoi…';
  }, 0);
  // Téléchargement ou envoi sans changement de page : le bouton revient de lui-même
  setTimeout(() => { bouton.disabled = false; if (bouton.dataset.texte) bouton.innerHTML = bouton.dataset.texte; }, 8000);
});
// Retour arrière du navigateur : la page restaurée retrouve des boutons actifs
window.addEventListener('pageshow', (e) => {
  if (e.persisted) document.querySelectorAll('button[data-texte]').forEach((b) => { b.disabled = false; b.innerHTML = b.dataset.texte; });
});

// Adresses e-mail : pas de correcteur orthographique ni de majuscule automatique
document.querySelectorAll('input[type=email]').forEach((i) => { i.spellcheck = false; i.autocapitalize = 'none'; });

/* ---------- Œil pour voir le mot de passe saisi ---------- */

function ajouterOeil(input) {
  if (input.dataset.oeil) return;
  input.dataset.oeil = '1';
  const conteneur = document.createElement('div');
  conteneur.className = 'champ-mdp';
  input.parentNode.insertBefore(conteneur, input);
  conteneur.appendChild(input);
  const bouton = document.createElement('button');
  bouton.type = 'button';
  bouton.className = 'voir-mdp';
  bouton.setAttribute('aria-label', 'Afficher le mot de passe');
  bouton.innerHTML = '<i class="bi bi-eye"></i>';
  bouton.addEventListener('click', () => {
    const visible = input.type === 'password';
    input.type = visible ? 'text' : 'password';
    bouton.innerHTML = `<i class="bi bi-eye${visible ? '-slash' : ''}"></i>`;
    bouton.setAttribute('aria-label', visible ? 'Masquer le mot de passe' : 'Afficher le mot de passe');
    input.focus();
  });
  conteneur.appendChild(bouton);
}
document.querySelectorAll('input[type="password"]').forEach(ajouterOeil);
// Par sécurité, le mot de passe est remasqué avant l'envoi du formulaire
document.addEventListener('submit', (e) => {
  e.target.querySelectorAll?.('input[data-oeil]').forEach((i) => { i.type = 'password'; });
}, true);

/* ---------- Choix « Autre » : précision facultative ---------- */
// <select name="x" data-autre> : si « Autre » est choisi, un champ x_autre apparaît (facultatif).

function preparerAutre(select) {
  const valeurAutre = select.dataset.autre || 'Autre';
  const champ = document.createElement('input');
  champ.type = 'text';
  champ.name = select.name + '_autre';
  champ.maxLength = 150;
  champ.className = 'form-control champ-autre' + (select.classList.contains('form-select-sm') ? ' form-control-sm' : '');
  champ.placeholder = select.dataset.autrePlaceholder || 'Précisez le motif (facultatif)';
  champ.setAttribute('aria-label', champ.placeholder);
  champ.value = select.dataset.autreValeur || '';
  select.insertAdjacentElement('afterend', champ);
  const maj = () => {
    const actif = select.value === valeurAutre;
    champ.classList.toggle('d-none', !actif);
    champ.disabled = !actif;
  };
  select.addEventListener('change', () => { maj(); if (!champ.disabled) champ.focus(); });
  maj();
}
document.querySelectorAll('select[data-autre]').forEach(preparerAutre);

/* ---------- Ajout rapide (catégorie, fournisseur…) sans quitter le formulaire ---------- */
// <button type="button" data-ajout-rapide="URL" data-cible="id_du_select" data-titre="…" data-libelle="…">

let modaleAjout = null;
document.addEventListener('click', (e) => {
  const declencheur = e.target.closest('[data-ajout-rapide]');
  if (!declencheur) return;
  e.preventDefault();
  if (!modaleAjout) {
    modaleAjout = document.createElement('div');
    modaleAjout.className = 'modal fade';
    modaleAjout.tabIndex = -1;
    modaleAjout.innerHTML = `
      <div class="modal-dialog modal-dialog-centered"><form class="modal-content" data-sans-confirmation>
        <div class="modal-header"><h2 class="modal-title h5"></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button></div>
        <div class="modal-body"><label class="form-label" for="ajoutRapideNom"></label>
          <input id="ajoutRapideNom" name="nom" class="form-control" required maxlength="120">
          <div class="invalid-feedback"></div></div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Annuler</button><button class="btn btn-primary">Ajouter</button></div>
      </form></div>`;
    document.body.appendChild(modaleAjout);
    modaleAjout.addEventListener('shown.bs.modal', () => modaleAjout.querySelector('input').focus());
  }
  const form = modaleAjout.querySelector('form');
  const champ = form.querySelector('input');
  modaleAjout.querySelector('.modal-title').textContent = declencheur.dataset.titre || 'Ajouter';
  form.querySelector('label').textContent = declencheur.dataset.libelle || 'Nom';
  champ.value = '';
  champ.classList.remove('is-invalid');
  const modal = bootstrap.Modal.getOrCreateInstance(modaleAjout);
  form.onsubmit = async (ev) => {
    ev.preventDefault();
    const bouton = form.querySelector('.btn-primary');
    bouton.disabled = true;
    try {
      const rep = await fetch(declencheur.dataset.ajoutRapide, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': jetonCsrf() },
        body: JSON.stringify({ nom: champ.value }),
      });
      const donnees = await rep.json();
      if (!rep.ok) {
        champ.classList.add('is-invalid');
        form.querySelector('.invalid-feedback').textContent = donnees.errors?.nom?.[0] || donnees.message || "L'ajout a échoué.";
        return;
      }
      const select = document.getElementById(declencheur.dataset.cible);
      select?.add(new Option(donnees.nom, donnees.id, true, true));
      select?.dispatchEvent(new Event('change'));
      modal.hide();
    } catch {
      champ.classList.add('is-invalid');
      form.querySelector('.invalid-feedback').textContent = 'Connexion impossible. Réessayez.';
    } finally {
      bouton.disabled = false;
    }
  };
  modal.show();
});

/* ---------- « Me rappeler plus tard » : le rappel disparaît tout de suite ---------- */
document.addEventListener('submit', async (e) => {
  const form = e.target;
  if (!form.matches?.('[data-reporter-rappel]')) return;
  e.preventDefault();
  form.closest('#rappelMdp')?.remove();
  try {
    await fetch(form.action, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': jetonCsrf() } });
  } catch { /* au pire, le rappel réapparaîtra à la page suivante */ }
});

/* ---------- Déconnexion après inactivité ---------- */
// Sans clic ni frappe pendant la durée prévue, la page se recharge : le serveur ferme alors
// la session et affiche la connexion (les données ne restent pas affichées sur un poste abandonné).
(() => {
  const minutes = Number(document.body.dataset.inactivite || 0);
  if (!minutes) return;
  let minuteur;
  const relancer = () => { clearTimeout(minuteur); minuteur = setTimeout(() => window.location.reload(), minutes * 60000 + 5000); };
  ['click', 'keydown', 'mousemove', 'scroll', 'touchstart'].forEach((ev) => document.addEventListener(ev, relancer, { passive: true }));
  relancer();
})();

/* ---------- Montants, menu mobile ---------- */

// Affiche « 1 250 000 » pendant la saisie d'un montant ; le serveur ignore les espaces.
function formaterMontant(input) {
  const chiffres = input.value.replace(/\D/g, '');
  input.value = chiffres ? Number(chiffres).toLocaleString('fr-FR').replace(/ | /g, ' ') : '';
}
document.addEventListener('input', (e) => {
  if (e.target.matches('[data-montant]')) formaterMontant(e.target);
});
document.querySelectorAll('[data-montant]').forEach(formaterMontant);

// Menu sur téléphone et tablette : voile sombre, bouton ✕ et touche Échap pour le refermer
(() => {
  const barre = document.querySelector('.barre');
  const bouton = document.querySelector('[data-ouvrir-menu]');
  if (!barre || !bouton) return;
  const voile = document.createElement('div');
  voile.className = 'voile-menu';
  voile.setAttribute('aria-hidden', 'true');
  document.body.appendChild(voile);
  const fermer = document.createElement('button');
  fermer.type = 'button';
  fermer.className = 'fermer-menu';
  fermer.setAttribute('aria-label', 'Fermer le menu');
  fermer.innerHTML = '<i class="bi bi-x-lg"></i>';
  barre.querySelector('.barre-entete')?.appendChild(fermer);

  const basculer = (ouvert) => {
    barre.classList.toggle('ouverte', ouvert);
    document.body.classList.toggle('menu-ouvert', ouvert);
    bouton.setAttribute('aria-expanded', ouvert ? 'true' : 'false');
    if (ouvert) {
      fermer.focus();
      // La page en cours est visible dès l'ouverture, même tout en bas du menu
      barre.querySelector('.lien.actif')?.scrollIntoView({ block: 'center' });
    } else bouton.focus();
  };
  bouton.setAttribute('aria-expanded', 'false');
  bouton.addEventListener('click', () => basculer(!barre.classList.contains('ouverte')));
  voile.addEventListener('click', () => basculer(false));
  fermer.addEventListener('click', () => basculer(false));
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && barre.classList.contains('ouverte')) basculer(false); });
  window.matchMedia('(min-width: 992px)').addEventListener('change', (m) => { if (m.matches) basculer(false); });
})();

// Téléphone : l'en-tête d'une page garde son action principale ; les autres (Excel, PDF, Importer…) passent dans « Plus »
(() => {
  if (!window.matchMedia('(max-width: 575.98px)').matches) return;
  document.querySelectorAll('.contenu > .entete-page > div:last-child').forEach((zone) => {
    const actions = [...zone.children].filter((el) => el.matches('a.btn, button.btn, form') && !el.querySelector('.dropdown-toggle') && !el.matches('.dropdown-toggle'));
    const secondaires = actions.filter((el) => !el.matches('.btn-primary') && !el.querySelector('.btn-primary'));
    if (actions.length < 3 || secondaires.length < 2) return;
    const menu = document.createElement('div');
    menu.className = 'dropdown';
    menu.innerHTML = '<button type="button" class="btn btn-outline-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">'
      + '<i class="bi bi-three-dots me-1"></i>Plus</button><ul class="dropdown-menu dropdown-menu-end"></ul>';
    const liste = menu.querySelector('ul');
    secondaires.forEach((el) => {
      const li = document.createElement('li');
      const bouton = el.matches('form') ? el.querySelector('button, a') : el;
      if (bouton) bouton.className = 'dropdown-item';
      el.classList.remove('d-inline', 'd-inline-block');
      li.appendChild(el);
      liste.appendChild(li);
    });
    zone.insertBefore(menu, zone.firstChild);
  });
})();

// Téléphone : un formulaire de filtres garde la recherche et « Filtrer » ; les autres critères se déplient à la demande
(() => {
  if (!window.matchMedia('(max-width: 575.98px)').matches) return;
  const parametres = new URLSearchParams(location.search);
  document.querySelectorAll('.contenu form.bloc').forEach((form) => {
    if ((form.getAttribute('method') || 'get').toLowerCase() !== 'get') return;
    const colonnes = [...form.children].filter((c) => c.querySelector('input:not([type=hidden]), select, button'));
    const champs = [...form.querySelectorAll('input:not([type=hidden]):not([type=submit]), select')];
    if (champs.length < 3) return;
    const recherche = champs.find((c) => c.matches('input[type=search], input[type=text], input:not([type])'));
    const garder = (c) => (recherche && c.contains(recherche)) || (c.querySelector('button, .btn') && !c.querySelector('input, select'));
    const repliables = colonnes.filter((c) => !garder(c));
    if (repliables.length < 2) return;
    const actifs = repliables.filter((c) => [...c.querySelectorAll('input, select')].some((ch) => ch.name && parametres.get(ch.name))).length;
    repliables.forEach((c) => c.classList.add('filtre-repliable'));
    form.classList.add('filtres-replies');
    const bascule = document.createElement('div');
    bascule.className = 'col-12 filtres-bascule-zone';
    bascule.innerHTML = '<button type="button" class="btn btn-sm btn-light w-100 d-flex align-items-center justify-content-center gap-1" aria-expanded="false">'
      + '<i class="bi bi-sliders"></i><span>Plus de filtres</span>' + (actifs ? ' <span class="badge rounded-pill text-bg-primary">' + actifs + '</span>' : '')
      + '<i class="bi bi-chevron-down ms-1 small"></i></button>';
    const bouton = bascule.querySelector('button');
    bouton.addEventListener('click', () => {
      const ouvert = form.classList.toggle('filtres-replies');
      bouton.setAttribute('aria-expanded', ouvert ? 'false' : 'true');
      bouton.querySelector('span').textContent = ouvert ? 'Plus de filtres' : 'Moins de filtres';
    });
    form.appendChild(bascule);
  });
})();

// Responsivité : tout tableau qui n'est pas déjà dans un cadre défilant y est placé,
// pour qu'aucune page ne déborde sur téléphone (le tableau défile, pas la page).
document.querySelectorAll('.contenu table.table').forEach((t) => {
  if (t.closest('.table-responsive')) return;
  const cadre = document.createElement('div');
  cadre.className = 'table-responsive';
  t.parentNode.insertBefore(cadre, t);
  cadre.appendChild(t);
});

// Téléphone : un tableau trop large pour l'écran s'affiche en cartes (une carte par ligne, chaque valeur avec son titre de colonne),
// au lieu de cacher le total et l'état hors de l'écran. Les tableaux de saisie (champs dans les lignes) gardent leur forme.
(() => {
  const telephone = window.matchMedia('(max-width: 575.98px)');
  const tableaux = [...document.querySelectorAll('.contenu .table-responsive > table.table')]
    .filter((t) => !t.matches('[data-cartes="non"]') && !t.tBodies[0]?.querySelector('input:not([type=hidden]):not([type=checkbox]), select, textarea'));
  const etiqueter = (t) => {
    const titres = [];
    // Sans en-tête de colonnes : les valeurs s'empilent simplement, sans étiquette
    [...(t.tHead?.rows[0]?.cells || [])].forEach((th) => { for (let i = 0; i < (th.colSpan || 1); i++) titres.push(th.textContent.trim()); });
    [...t.tBodies].forEach((tb) => [...tb.rows].forEach((tr) => {
      let col = 0;
      let titre = null;
      [...tr.cells].forEach((td) => {
        if (titres[col] && td.colSpan === 1 && !td.hasAttribute('data-label')) td.setAttribute('data-label', titres[col]);
        // Titre de la carte : la première colonne nommée (numéro, nom) ; une photo avant elle se place à sa gauche
        if (!titre && td.colSpan === 1 && titres[col]) { titre = td; td.classList.add('carte-titre'); }
        else if (!titre && !titres[col] && td.colSpan === 1) td.classList.add('carte-vignette');
        col += td.colSpan || 1;
      });
    }));
  };
  const adapter = () => tableaux.forEach((t) => {
    t.classList.remove('en-cartes');
    if (!telephone.matches) return;
    const cadre = t.parentElement;
    if (cadre.scrollWidth > cadre.clientWidth + 4) { etiqueter(t); t.classList.add('en-cartes'); }
  });
  adapter();
  telephone.addEventListener('change', adapter);
  let attente;
  window.addEventListener('resize', () => { clearTimeout(attente); attente = setTimeout(adapter, 200); });
})();

// Recherche globale (Ctrl+K, ⌘K ou « / ») : pages du menu (trouvées ici, selon les droits affichés) et données de la boutique (serveur)
(() => {
  const modale = document.getElementById('modaleRecherche');
  const champ = document.getElementById('champRecherche');
  if (!modale || !champ || !window.bootstrap) return;
  const fenetre = bootstrap.Modal.getOrCreateInstance(modale);
  const liste = document.getElementById('resultatsRecherche');
  const aide = document.getElementById('aideRecherche');
  const sansAccents = (t) => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
  const pages = [...document.querySelectorAll('.barre nav a[href], .barre a.nav-lien[href], aside a[href]')]
    .map((a) => ({ libelle: a.textContent.replace(/\s+/g, ' ').trim().replace(/\s\d+$/, ''), url: a.href }))
    .filter((p, i, t) => p.libelle && t.findIndex((x) => x.url === p.url) === i);
  let choix = 0, attente, requete;

  const afficher = (groupes) => {
    const q = champ.value.trim();
    aide.hidden = q.length >= 2;
    if (q.length < 2) { liste.innerHTML = ''; return; }
    const tous = groupes.filter((g) => g.resultats.length);
    if (!tous.length) { liste.innerHTML = `<div class="px-3 py-4 text-doux">Aucun résultat pour « ${echapper(q)} ».</div>`; return; }
    let n = 0;
    liste.innerHTML = tous.map((g) => `<div class="recherche-groupe"><i class="bi bi-${echapper(g.icone)} me-1"></i>${echapper(g.titre)}</div>`
      + g.resultats.map((r) => `<a href="${echapper(r.url)}" class="recherche-resultat" role="option" id="rr${n}" data-n="${n++}">
          <span class="fw-semibold">${echapper(r.libelle)}</span>${r.detail ? `<span class="small text-doux">${echapper(r.detail)}</span>` : ''}</a>`).join('')).join('');
    surligner(0);
  };
  const surligner = (n) => {
    const items = liste.querySelectorAll('.recherche-resultat');
    if (!items.length) return;
    choix = (n + items.length) % items.length;
    items.forEach((a, i) => a.setAttribute('aria-selected', i === choix ? 'true' : 'false'));
    champ.setAttribute('aria-activedescendant', 'rr' + choix);
    items[choix].scrollIntoView({ block: 'nearest' });
  };
  const chercher = () => {
    const q = champ.value.trim();
    const mot = sansAccents(q);
    const pagesTrouvees = q.length >= 2 ? pages.filter((p) => sansAccents(p.libelle).includes(mot)).slice(0, 5) : [];
    const groupePages = { titre: 'Pages', icone: 'signpost-split', resultats: pagesTrouvees.map((p) => ({ libelle: p.libelle, url: p.url })) };
    afficher([groupePages]);
    clearTimeout(attente);
    requete?.abort();
    if (q.length < 2) return;
    attente = setTimeout(async () => {
      requete = new AbortController();
      try {
        const r = await fetch(champ.dataset.url + '?q=' + encodeURIComponent(q), { headers: { Accept: 'application/json' }, signal: requete.signal });
        if (!r.ok) return;
        const { groupes } = await r.json();
        if (champ.value.trim() === q) afficher([groupePages, ...groupes]);
      } catch (e) { /* recherche annulée par une frappe plus récente, ou hors connexion */ }
    }, 200);
  };

  champ.addEventListener('input', chercher);
  champ.addEventListener('keydown', (e) => {
    if (e.key === 'ArrowDown') { e.preventDefault(); surligner(choix + 1); }
    if (e.key === 'ArrowUp') { e.preventDefault(); surligner(choix - 1); }
    if (e.key === 'Enter') { const a = liste.querySelector('[aria-selected="true"]'); if (a) { e.preventDefault(); location.href = a.href; } }
  });
  liste.addEventListener('mousemove', (e) => { const a = e.target.closest('.recherche-resultat'); if (a) surligner(Number(a.dataset.n)); });
  modale.addEventListener('shown.bs.modal', () => { champ.focus(); champ.select(); });
  document.querySelectorAll('[data-ouvrir-recherche]').forEach((b) => b.addEventListener('click', () => fenetre.show()));
  document.addEventListener('keydown', (e) => {
    const saisie = e.target.closest?.('input, textarea, select, [contenteditable="true"]');
    if (((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') || (e.key === '/' && !saisie && !e.ctrlKey && !e.metaKey && !e.altKey)) {
      e.preventDefault();
      fenetre.show();
    }
  });
})();

window.echapper = echapper;
window.gnf = (n) => Math.round(n || 0).toLocaleString('fr-FR').replace(/ | /g, ' ') + ' GNF';
window.nombre = (v) => Number(String(v ?? '').replace(/\D/g, '')) || 0;

// Focus automatique seulement sur ordinateur : sur téléphone, le clavier qui surgit cache le formulaire
if (window.matchMedia('(min-width: 992px)').matches && !document.querySelector('.contenu .is-invalid')) {
  document.querySelector('[data-focus-ordinateur]')?.focus();
}

// Champs obligatoires : un astérisque discret après le libellé (les autres champs sont facultatifs)
document.querySelectorAll('.contenu [required]:not([type=checkbox]):not([type=radio]):not([type=hidden])').forEach((champ) => {
  const libelle = champ.id && document.querySelector(`.contenu label[for="${CSS.escape(champ.id)}"]`);
  if (!libelle || libelle.querySelector('.requis') || libelle.classList.contains('visually-hidden')) return;
  libelle.insertAdjacentHTML('beforeend', '<span class="requis" title="Obligatoire" aria-hidden="true"> *</span>');
});

// Thème clair/sombre : préférence personnelle, appliquée tout de suite puis mémorisée côté serveur
(() => {
  const bouton = document.getElementById('basculerTheme');
  if (!bouton) return;
  bouton.addEventListener('click', async () => {
    const suivant = document.documentElement.dataset.theme === 'sombre' ? 'clair' : 'sombre';
    document.documentElement.dataset.theme = suivant;
    document.documentElement.dataset.bsTheme = suivant === 'sombre' ? 'dark' : 'light';
    bouton.innerHTML = `<i class="bi bi-${suivant === 'sombre' ? 'sun' : 'moon-stars'} me-2"></i>${suivant === 'sombre' ? 'Thème clair' : 'Thème sombre'}`;
    try {
      await fetch(bouton.dataset.url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': jetonCsrf() },
        body: JSON.stringify({ theme: suivant }),
      });
    } catch {
      // Le thème reste appliqué localement sur cette page ; non mémorisé, il sera reproposé à la prochaine visite
    }
  });
})();
