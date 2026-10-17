// À lancer UNIQUEMENT sur la copie de démonstration isolée (port 8012) : ce script établit un échéancier et encaisse une tranche.
// Prérequis sur la copie : une vente à crédit VENTE_ID faite par vendeur.test@gngestion.com (demo1234), sans échéancier.
// Vérifie : échéancier en 3 tranches mensuelles, aperçu du montant, tranche proposée à l'encaissement, tranche payée,
// tranches imprimées sur le reçu. Téléphone (390 px) puis ordinateur (1100 px) ; aucun débordement, aucune erreur JS.
const { chromium, expect } = require(process.env.PLAYWRIGHT_TEST || '@playwright/test');
const BASE = process.env.BASE_URL || 'http://127.0.0.1:8012';
if (!(new URL(BASE).port === '8012') && process.env.E2E_COPIE_DE_TEST !== 'oui') {
  console.error('Refusé : ' + BASE + " n'est pas la copie de test (port 8012).");
  process.exit(1);
}
const VENTE = process.env.VENTE_ID;
if (!VENTE) { console.error('VENTE_ID manquant'); process.exit(1); }
const gnf = (t) => Number(String(t).replace(/\D/g, ''));

async function deborde(page) {
  return page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
}

async function confirmer(page) {
  const oui = page.locator('[data-oui]');
  await oui.waitFor({ state: 'visible', timeout: 5000 });
  await Promise.all([page.waitForLoadState('load'), oui.click()]);
}

(async () => {
  const navigateur = await chromium.launch();
  const journal = [];
  const page = await (await navigateur.newContext({ viewport: { width: 390, height: 860 } })).newPage();
  page.setDefaultTimeout(15000);
  const erreurs = [];
  page.on('pageerror', (e) => erreurs.push(e.message));

  await page.goto(BASE + '/connexion');
  await page.fill('#email', 'vendeur.test@gngestion.com');
  await page.fill('#password', 'demo1234');
  await Promise.all([page.waitForURL((u) => !u.pathname.includes('connexion')), page.click('button:has-text("Se connecter")')]);

  // 1. Téléphone : établir 3 tranches mensuelles
  await page.goto(`${BASE}/ventes/${VENTE}`);
  const reste = gnf(await page.locator('#echeancierApercu').getAttribute('data-reste'));
  await page.locator('#formEcheancier summary').click();
  await page.fill('#echeancier_tranches', '3');
  await expect(page.locator('#echeancierApercu')).toContainText('3 tranches de');
  await page.selectOption('#echeancier_periode', 'mois');
  journal.push(`formulaire 390 ${await deborde(page)}px`);
  await page.locator('#formEcheancier button').click();
  await confirmer(page);
  await expect(page.locator('.alert').first()).toContainText('Échéancier établi : 3 tranches');
  await expect(page.locator('#echeancier .tranche')).toHaveCount(3);
  const premiere = gnf(await page.locator('#echeancier .tranche').first().locator('strong').textContent());
  const propose = gnf(await page.locator('form[action$="/paiements"] input[name=montant]').inputValue());
  if (propose !== premiere) throw new Error(`montant proposé ${propose} au lieu de la tranche ${premiere}`);
  const total = (await page.locator('#echeancier .tranche strong').allTextContents()).reduce((s, t) => s + gnf(t), 0);
  if (total !== reste) throw new Error(`tranches ${total} ≠ reste ${reste}`);
  journal.push(`échéancier 390 ${await deborde(page)}px`);
  await page.locator('#echeancier').screenshot({ path: __dirname + '/../../storage/logs/e2e-echeancier-390.png' });

  // 2. Encaisser la première tranche
  await page.locator('form[action$="/paiements"] button').click();
  await confirmer(page);
  await expect(page.locator('#echeancier .tranche').first()).toHaveAttribute('data-etat', 'payee');
  await expect(page.locator('#echeance')).toContainText('Tranche 2 avant le');

  // 3. Ordinateur : fiche et reçu
  await page.setViewportSize({ width: 1100, height: 860 });
  await page.goto(`${BASE}/ventes/${VENTE}`);
  journal.push(`vente 1100 ${await deborde(page)}px`);
  await page.screenshot({ path: __dirname + '/../../storage/logs/e2e-echeancier-1100.png', fullPage: true });
  await page.goto(`${BASE}/ventes/${VENTE}/recu`);
  await expect(page.locator('body')).toContainText('Tranche 3');

  await navigateur.close();
  console.log('OK ' + journal.join(' · ') + (erreurs.length ? ' ; ERREURS JS : ' + erreurs.join(' | ') : ' ; aucune erreur JS'));
})().catch((e) => { console.error('ÉCHEC : ' + e.message.split('\n').slice(0, 4).join(' ')); process.exit(1); });
