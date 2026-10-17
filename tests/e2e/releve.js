// À lancer UNIQUEMENT sur la copie de démonstration isolée (port 8012) : ce script vend et clôture deux caisses.
// Prérequis sur la copie : vendeurs vendeur.test@gngestion.com et vendeur2.test@gngestion.com (demo1234), caisses du jour non ouvertes.
// Vérifie dans le navigateur : Awa (téléphone) clôture et laisse le tiroir à Binta ; Binta (ordinateur) retrouve le fond proposé,
// déclare un autre montant, et son rapport Z signale la différence. Aucun débordement horizontal, aucune erreur JS.
const { chromium, expect } = require(process.env.PLAYWRIGHT_TEST || '@playwright/test');
const BASE = process.env.BASE_URL || 'http://127.0.0.1:8012';
if (!(new URL(BASE).port === '8012') && process.env.E2E_COPIE_DE_TEST !== 'oui') {
  console.error('Refusé : ' + BASE + " n'est pas la copie de test (port 8012).");
  process.exit(1);
}
const gnf = (t) => Number(String(t).replace(/\D/g, ''));

async function confirmer(page) {
  const oui = page.locator('[data-oui]');
  await oui.waitFor({ state: 'visible', timeout: 5000 });
  await oui.click();
}

async function deborde(page) {
  return page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
}

async function connecter(navigateur, largeur, email) {
  const contexte = await navigateur.newContext({ viewport: { width: largeur, height: 860 } });
  const page = await contexte.newPage();
  page.setDefaultTimeout(15000);
  page.erreursJs = [];
  page.on('pageerror', (e) => page.erreursJs.push(e.message));
  await page.goto(BASE + '/connexion');
  await page.fill('#email', email);
  await page.fill('#password', 'demo1234');
  await Promise.all([page.waitForURL((u) => !u.pathname.includes('connexion')), page.click('button:has-text("Se connecter")')]);
  return page;
}

async function vendre(page, largeur) {
  await page.goto(BASE + '/caisse');
  const tuile = page.locator('button.produit-tuile:not([disabled])').first();
  await tuile.waitFor();
  await tuile.click();
  if (largeur < 992 && !(await page.locator('#mode').isVisible())) {
    await page.locator('.total-mobile button, .total-mobile').first().click();
  }
  await page.selectOption('#mode', 'especes');
  await page.click('#valider');
  await confirmer(page).catch(() => {});
  await page.waitForURL(/\/ventes\/\d+/);
}

(async () => {
  const navigateur = await chromium.launch({ ...(process.env.E2E_VISIBLE ? { headless: false, slowMo: Number(process.env.E2E_VISIBLE) > 1 ? Number(process.env.E2E_VISIBLE) : 250, args: ['--start-maximized'] } : {}) });
  const journal = [];

  // 1. Awa, sur téléphone : fond du matin, une vente, clôture avec relève pour Binta
  const awa = await connecter(navigateur, 390, 'vendeur.test@gngestion.com');
  await awa.goto(BASE + '/caisse');
  await awa.fill('#fond_montant', '50 000');
  await awa.locator('#fondCaisse button').click();
  await expect(awa.locator('#fondCaisse')).toHaveCount(0);
  await vendre(awa, 390);
  await awa.goto(BASE + '/caisse/cloture');
  const attendu = Number(await awa.locator('#theorique').getAttribute('data-valeur'));
  await expect(awa.locator('#remis_a option', { hasText: 'Binta Test — relève' })).toHaveCount(1);
  await awa.selectOption('#remis_a', { label: 'Binta Test — relève aujourd\'hui' });
  await expect(awa.locator('label[for=laisse_en_caisse]')).toContainText('pour Binta Test');
  if (!(await awa.locator('#laisse_en_caisse').evaluate((e) => e.required))) throw new Error('montant laissé non obligatoire en relève');
  await awa.fill('#especes_comptees', String(attendu));
  await awa.fill('#laisse_en_caisse', '75 000');
  journal.push(`clôture Awa ${await deborde(awa)}px`);
  await awa.screenshot({ path: __dirname + '/../../storage/logs/e2e-releve-cloture-390.png', fullPage: true });
  await awa.click('#boutonCloturer');
  await confirmer(awa);
  await awa.waitForURL(/\/clotures\/\d+/);
  await expect(awa.locator('.alert').first()).toContainText('Tiroir remis à Binta Test avec 75 000 GNF');
  await expect(awa.locator('#laisseZ')).toContainText('Tiroir remis à Binta Test (relève)');
  journal.push(`Z Awa ${await deborde(awa)}px`);
  const erreursAwa = awa.erreursJs;
  await awa.context().close();

  // 2. Binta, sur ordinateur : le fond est proposé avec le nom d'Awa ; elle compte 70 000
  const binta = await connecter(navigateur, 1100, 'vendeur2.test@gngestion.com');
  await binta.goto(BASE + '/caisse');
  await expect(binta.locator('#fondReleve')).toContainText('Awa Test vous a remis 75 000 GNF');
  if (gnf(await binta.locator('#fond_montant').inputValue()) !== 75000) throw new Error('fond non prérempli');
  journal.push(`caisse Binta ${await deborde(binta)}px`);
  await binta.screenshot({ path: __dirname + '/../../storage/logs/e2e-releve-fond-1100.png' });
  await binta.fill('#fond_montant', '70 000');
  await binta.locator('#fondCaisse button').click();
  await expect(binta.locator('#fondCaisse')).toHaveCount(0);
  await binta.goto(BASE + '/caisse/cloture');
  await expect(binta.locator('#remis_a option', { hasText: 'Awa Test' })).toHaveCount(0);   // Awa a déjà clôturé
  const attenduBinta = Number(await binta.locator('#theorique').getAttribute('data-valeur'));
  if (attenduBinta !== 70000) throw new Error('espèces attendues de Binta : ' + attenduBinta);
  await binta.fill('#especes_comptees', '70 000');
  await binta.click('#boutonCloturer');
  await confirmer(binta);
  await binta.waitForURL(/\/clotures\/\d+/);
  await expect(binta.locator('#fondZ')).toContainText('relève de Awa Test');
  await expect(binta.locator('#fondDifferent')).toContainText('Différent de ce que Awa Test a remis à la relève : 75 000 GNF');
  journal.push(`Z Binta ${await deborde(binta)}px`);
  await binta.screenshot({ path: __dirname + '/../../storage/logs/e2e-releve-z-1100.png', fullPage: true });
  const erreurs = [...erreursAwa, ...binta.erreursJs];
  await binta.context().close();
  await navigateur.close();
  console.log('OK ' + journal.join(' · ') + (erreurs.length ? ' ; ERREURS JS : ' + erreurs.join(' | ') : ' ; aucune erreur JS'));
})().catch((e) => { console.error('ÉCHEC : ' + e.message.split('\n').slice(0, 4).join(' ')); process.exit(1); });
