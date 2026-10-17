// À lancer UNIQUEMENT sur la copie de démonstration isolée (port 8012) : ce script encaisse un acompte et met de la marchandise de côté.
// Prérequis sur la copie : gérant de test gerant.test@gngestion.com (demo1234), MISE = JSON {devis, produit, designation} d'un devis sans acompte.
// Vérifie : acompte, mise de côté (confirmation, barre de paiement), caisse (tuile « mis de côté »), fiche produit, liste filtrée,
// remise en vente. Téléphone (390 px) puis ordinateur (1100 px) ; aucun débordement, aucune erreur JS.
const { chromium, expect } = require(process.env.PLAYWRIGHT_TEST || '@playwright/test');
const BASE = process.env.BASE_URL || 'http://127.0.0.1:8012';
if (!(new URL(BASE).port === '8012') && process.env.E2E_COPIE_DE_TEST !== 'oui') {
  console.error('Refusé : ' + BASE + " n'est pas la copie de test (port 8012).");
  process.exit(1);
}
const MISE = JSON.parse(process.env.MISE || 'null');
if (!MISE) { console.error('MISE manquant'); process.exit(1); }
const deborde = (page) => page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
let etape = 'connexion';

(async () => {
  const navigateur = await chromium.launch();
  const page = await (await navigateur.newContext({ viewport: { width: 390, height: 860 }, locale: 'fr-FR' })).newPage();
  page.setDefaultTimeout(15000);
  const erreurs = [];
  page.on('pageerror', (e) => erreurs.push(e.message));
  const journal = [];
  const confirmer = async () => { await page.locator('[data-oui]').waitFor({ state: 'visible' }); await page.locator('[data-oui]').click(); };

  await page.goto(BASE + '/connexion');
  await page.fill('#email', 'gerant.test@gngestion.com');
  await page.fill('#password', 'demo1234');
  await Promise.all([page.waitForURL((u) => !u.pathname.includes('connexion')), page.click('button:has-text("Se connecter")')]);

  // 1. Devis : la mise de côté est proposée après un premier acompte
  etape = '1 acompte';
  await page.goto(`${BASE}/devis/${MISE.devis}`);
  await expect(page.locator('#formMiseDeCote')).toHaveCount(0);
  await page.fill('#montant_acompte', '10000');
  await page.selectOption('#mode_acompte', 'orange_money');
  await page.click('#formAcompte button');
  await confirmer();
  await expect(page.locator('.alert-success').first()).toContainText('Acompte');

  etape = '2 mise de côté';
  await expect(page.locator('#formMiseDeCote')).toBeVisible();
  journal.push(`devis 390 ${await deborde(page)}px`);
  await page.click('#formMiseDeCote button');
  await confirmer();
  await expect(page.locator('#miseDeCote')).toContainText('Marchandise mise de côté');
  await expect(page.locator('#miseDeCote .progress-bar')).toBeVisible();
  await expect(page.locator('h1')).toContainText('Mis de côté');
  await page.screenshot({ path: __dirname + '/../../storage/logs/e2e-mise-de-cote-390.png', fullPage: true });

  // 3. Caisse : la tuile du produit indique la quantité mise de côté
  etape = '3 caisse';
  await page.goto(BASE + '/caisse');
  const tuile = page.locator(`.produit-tuile[data-id="${MISE.produit}"]`);
  await expect(tuile).toContainText('2 mis de côté');
  journal.push(`caisse 390 ${await deborde(page)}px`);

  // 4. Fiche produit et liste des devis mis de côté
  etape = '4 fiche et liste';
  await page.goto(`${BASE}/produits/${MISE.produit}`);
  await expect(page.locator('#stockMisDeCote')).toContainText('dont 2 mis de côté');
  await page.locator('#stockMisDeCote').click();
  await expect(page.locator('main')).toContainText('Mis de côté');
  await expect(page.locator(`a[href$="/devis/${MISE.devis}"]`).first()).toBeVisible();
  journal.push(`liste 390 ${await deborde(page)}px`);

  // 5. Ordinateur : remettre la marchandise en vente
  etape = '5 remise en vente';
  await page.setViewportSize({ width: 1100, height: 860 });
  await page.goto(`${BASE}/devis/${MISE.devis}`);
  journal.push(`devis 1100 ${await deborde(page)}px`);
  await page.click('#miseDeCote button:has-text("Remettre la marchandise en vente")');
  await confirmer();
  await expect(page.locator('#miseDeCote')).toHaveCount(0);
  await expect(page.locator('#formMiseDeCote')).toBeVisible();

  await navigateur.close();
  console.log('OK ' + journal.join(' · ') + (erreurs.length ? ' ; ERREURS JS : ' + erreurs.join(' | ') : ' ; aucune erreur JS'));
})().catch((e) => { console.error('ÉCHEC (' + etape + ') : ' + e.message.split('\n').slice(0, 4).join(' ')); process.exit(1); });
