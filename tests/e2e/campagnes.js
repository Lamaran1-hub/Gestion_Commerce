// À lancer UNIQUEMENT sur la copie de démonstration isolée (port 8012) : ce script crée une campagne et passe une commande sur la vitrine.
// Prérequis sur la copie : vitrine publiée, gérant de test gerant.test@gngestion.com (demo1234), PRODUIT = JSON {slug, id, designation} d'un produit en vitrine.
// Vérifie : création de la campagne et de son lien, arrivée d'un visiteur par le lien (bandeau, produit « À la une » en tête),
// commande rattachée à la campagne, résultats (visites, commandes). Téléphone (390 px) puis ordinateur (1100 px). Le lien WhatsApp n'est jamais ouvert.
const { chromium, expect } = require(process.env.PLAYWRIGHT_TEST || '@playwright/test');
const BASE = process.env.BASE_URL || 'http://127.0.0.1:8012';
if (!(new URL(BASE).port === '8012') && process.env.E2E_COPIE_DE_TEST !== 'oui') {
  console.error('Refusé : ' + BASE + " n'est pas la copie de test (port 8012).");
  process.exit(1);
}
const PRODUIT = JSON.parse(process.env.PRODUIT || 'null');
if (!PRODUIT) { console.error('PRODUIT manquant'); process.exit(1); }
const deborde = (page) => page.evaluate(() => document.documentElement.scrollWidth - innerWidth);

(async () => {
  const navigateur = await chromium.launch();
  const erreurs = [];
  const journal = [];
  const nouvellePage = async (largeur) => {
    const p = await (await navigateur.newContext({ viewport: { width: largeur, height: 860 }, locale: 'fr-FR' })).newPage();
    p.setDefaultTimeout(15000);
    p.on('pageerror', (e) => erreurs.push(e.message));
    return p;
  };

  // 1. Gérant sur téléphone : nouvelle campagne avec un produit mis en avant
  const gerant = await nouvellePage(390);
  await gerant.goto(BASE + '/connexion');
  await gerant.fill('#email', 'gerant.test@gngestion.com');
  await gerant.fill('#password', 'demo1234');
  await Promise.all([gerant.waitForURL((u) => !u.pathname.includes('connexion')), gerant.click('button:has-text("Se connecter")')]);
  await gerant.goto(BASE + '/campagnes');
  const nom = 'Essai pub ' + Date.now().toString().slice(-5);
  await gerant.fill('#n_nom', nom);
  await gerant.selectOption('#n_canal', 'facebook');
  await gerant.fill('#n_budget', '50000');
  await gerant.fill('#n_message', 'Offre spéciale campagne test');
  await gerant.fill('#nouvelleCampagne input[type=search]', PRODUIT.designation);
  await gerant.check(`#n_p${PRODUIT.id}`);
  journal.push(`formulaire 390 ${await deborde(gerant)}px`);
  await Promise.all([gerant.waitForURL(/\/campagnes$/), gerant.click('#nouvelleCampagne button:has-text("Créer la campagne")')]);
  const carte = gerant.locator('article.campagne', { hasText: nom });
  await expect(carte).toBeVisible();
  const lien = await carte.locator('input[readonly]').inputValue();
  if (!/\/vitrine\/[^?]+\?c=[a-z2-9]{6}$/.test(lien)) throw new Error('lien inattendu : ' + lien);
  await carte.locator('[data-copier]').click();
  await expect(carte.locator('[data-copier]')).toContainText('Copié');
  journal.push(`campagnes 390 ${await deborde(gerant)}px`);

  // 2. Visiteur venu par le lien (sans compte) : bandeau, produit à la une en tête, commande
  const visiteur = await nouvellePage(390);
  await visiteur.goto(lien.replace(/^https?:\/\/[^/]+/, BASE));
  await expect(visiteur.locator('#bandeauCampagne')).toContainText('Offre spéciale campagne test');
  const premiere = visiteur.locator('#grille .carte-produit').first();
  await expect(premiere).toContainText(PRODUIT.designation);
  await expect(premiere.locator('.badge')).toHaveText('À la une');
  await premiere.locator('[data-plus]').click();
  await visiteur.click('#ouvrirPanier');
  await visiteur.fill('#nom', 'Client Campagne');
  await visiteur.fill('#telephone', '620 55 66 77');
  await visiteur.waitForTimeout(2200); // délai anti-robot du formulaire public
  journal.push(`vitrine 390 ${await deborde(visiteur)}px`);
  await Promise.all([visiteur.waitForURL(/\/merci$/), visiteur.click('#formCommande button:has-text("Envoyer ma commande")')]);

  // 3. Résultats côté gérant, sur ordinateur
  await gerant.setViewportSize({ width: 1100, height: 860 });
  await gerant.reload();
  const resultats = gerant.locator('article.campagne', { hasText: nom }).locator('.resultats-campagne');
  await expect(resultats.locator('> div').nth(0)).toContainText('1');
  await expect(resultats.locator('> div').nth(1)).toContainText('1');
  journal.push(`campagnes 1100 ${await deborde(gerant)}px`);
  await gerant.screenshot({ path: __dirname + '/../../storage/logs/e2e-campagnes-1100.png', fullPage: true });
  await gerant.locator('article.campagne', { hasText: nom }).locator('a:has-text("Voir les commandes")').click();
  await expect(gerant.locator('body')).toContainText('Commandes venues de la campagne');
  await gerant.locator('tbody tr a').first().click();
  await expect(gerant.locator('#origineCampagne')).toContainText(nom);

  await navigateur.close();
  console.log('OK ' + journal.join(' · ') + (erreurs.length ? ' ; ERREURS JS : ' + erreurs.join(' | ') : ' ; aucune erreur JS'));
})().catch((e) => { console.error('ÉCHEC : ' + e.message.split('\n').slice(0, 4).join(' ')); process.exit(1); });
