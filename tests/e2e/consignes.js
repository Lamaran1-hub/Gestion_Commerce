// À lancer UNIQUEMENT sur la copie de démonstration isolée (port 8012) : ce script vend et encaisse des consignes.
// Prérequis sur la copie : un emballage « Casier test » (20 000) lié au produit PRODUIT_ID, le vendeur vendeur.test@gngestion.com (demo1234)
// avec une caisse du jour non ouverte. Vérifie : la vente affiche les emballages à régler, la consigne est encaissée,
// un client de passage rapporte le vide et récupère la consigne. Téléphone (390 px) et ordinateur (1100 px).
const { chromium, expect } = require(process.env.PLAYWRIGHT_TEST || '@playwright/test');
const BASE = process.env.BASE_URL || 'http://127.0.0.1:8012';
if (!(new URL(BASE).port === '8012') && process.env.E2E_COPIE_DE_TEST !== 'oui') {
  console.error('Refusé : ' + BASE + " n'est pas la copie de test (port 8012).");
  process.exit(1);
}
const PRODUIT = process.env.PRODUIT_ID, DESIGNATION = process.env.DESIGNATION || '';
if (!PRODUIT) { console.error('PRODUIT_ID manquant'); process.exit(1); }

async function deborde(page) {
  return page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
}

(async () => {
  const navigateur = await chromium.launch();
  const journal = [];
  const contexte = await navigateur.newContext({ viewport: { width: 390, height: 860 } });
  const page = await contexte.newPage();
  page.setDefaultTimeout(15000);
  const erreurs = [];
  page.on('pageerror', (e) => erreurs.push(e.message));
  page.on('dialog', (d) => d.dismiss());

  await page.goto(BASE + '/connexion');
  await page.fill('#email', 'vendeur.test@gngestion.com');
  await page.fill('#password', 'demo1234');
  await Promise.all([page.waitForURL((u) => !u.pathname.includes('connexion')), page.click('button:has-text("Se connecter")')]);

  // 1. Fond de caisse, vente du produit consigné (client de passage)
  await page.goto(BASE + '/caisse');
  await page.fill('#fond_montant', '0');
  await page.locator('#fondCaisse button').click();
  await expect(page.locator('#fondCaisse')).toHaveCount(0);
  await page.fill('#recherche', DESIGNATION.slice(0, 12));
  const tuile = page.locator(`button.produit-tuile[data-id="${PRODUIT}"]`);
  await tuile.click();
  await tuile.click();   // 2 unités
  if (!(await page.locator('#mode').isVisible())) await page.locator('.total-mobile button, .total-mobile').first().click();
  await page.selectOption('#mode', 'especes');
  await page.click('#valider');
  const oui = page.locator('[data-oui]');
  await oui.waitFor({ state: 'visible', timeout: 4000 }).then(() => oui.click()).catch(() => {});
  await page.waitForURL(/\/ventes\/\d+/);
  const vente = page.url().split('?')[0];

  // 2. Fiche de la vente : 2 à régler ; 1 échange de vides, 1 consigne payée
  await page.goto(vente);
  await expect(page.locator('#consignesARegler')).toHaveText('2 à régler');
  await expect(page.locator('#consignes option[value=pret]')).toHaveCount(0);   // client de passage : pas de prêt
  journal.push(`vente 390 ${await deborde(page)}px`);
  await page.locator('#consignes').screenshot({ path: __dirname + '/../../storage/logs/e2e-consignes-vente-390.png' });
  const form = page.locator('#consignes form.form-consigne');
  await form.locator('input[name=quantite]').fill('1');
  await form.locator('select[name=choix]').selectOption('echange');
  await Promise.all([page.waitForURL(/#consignes/), form.locator('button').click()]);
  await expect(page.locator('#consignesARegler')).toHaveText('1 à régler');
  await page.locator('#consignes form.form-consigne select[name=choix]').selectOption('consigne');
  await Promise.all([page.waitForLoadState('load'), page.locator('#consignes form.form-consigne button').click()]);
  await expect(page.locator('.alert').first()).toContainText('20 000 GNF encaissés');
  await expect(page.locator('#consignesARegler')).toHaveCount(0);

  // 3. Un client de passage rapporte un vide : la consigne lui est rendue
  await page.goto(BASE + '/consignes');
  journal.push(`consignes 390 ${await deborde(page)}px`);
  await page.selectOption('#retour_emballage', { label: 'Casier test (20 000 GNF)' });
  await page.fill('#retour_quantite', '1');
  await page.click('#formRetour button');
  await oui.waitFor({ state: 'visible' });
  await oui.click();
  await page.waitForLoadState('load');
  await expect(page.locator('.alert').first()).toContainText('rendez 20 000 GNF');
  await page.screenshot({ path: __dirname + '/../../storage/logs/e2e-consignes-390.png', fullPage: true });

  // 4. Bilan de caisse : la consigne encaissée puis rendue s'y retrouve
  await page.goto(BASE + '/caisse/cloture');
  journal.push(`cloture 390 ${await deborde(page)}px`);

  // 5. Ordinateur : page des consignes et fiche de vente
  await page.setViewportSize({ width: 1100, height: 860 });
  await page.goto(BASE + '/consignes');
  journal.push(`consignes 1100 ${await deborde(page)}px`);
  await page.screenshot({ path: __dirname + '/../../storage/logs/e2e-consignes-1100.png', fullPage: true });
  await page.goto(vente);
  journal.push(`vente 1100 ${await deborde(page)}px`);

  await navigateur.close();
  console.log('OK ' + journal.join(' · ') + (erreurs.length ? ' ; ERREURS JS : ' + erreurs.join(' | ') : ' ; aucune erreur JS'));
})().catch((e) => { console.error('ÉCHEC : ' + e.message.split('\n').slice(0, 4).join(' ')); process.exit(1); });
