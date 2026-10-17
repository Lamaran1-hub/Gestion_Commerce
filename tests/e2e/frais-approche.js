// À lancer UNIQUEMENT sur la copie de démonstration isolée (port 8012) : ce script enregistre une réception avec frais d'approche.
// Prérequis sur la copie : le gérant de test gerant.test@gngestion.com (demo1234), PRODUITS = JSON [{id, designation, prix_achat}] de 2 produits.
// Vérifie : coût de revient affiché en direct sous chaque ligne, identique à celui calculé par le serveur sur la fiche de réception.
// Téléphone (390 px) puis ordinateur (1100 px) ; aucun débordement, aucune erreur JS.
const { chromium, expect } = require(process.env.PLAYWRIGHT_TEST || '@playwright/test');
const BASE = process.env.BASE_URL || 'http://127.0.0.1:8012';
if (!(new URL(BASE).port === '8012') && process.env.E2E_COPIE_DE_TEST !== 'oui') {
  console.error('Refusé : ' + BASE + " n'est pas la copie de test (port 8012).");
  process.exit(1);
}
const PRODUITS = JSON.parse(process.env.PRODUITS || '[]');
if (PRODUITS.length < 2) { console.error('PRODUITS manquants'); process.exit(1); }
const gnf = (t) => Number(String(t).replace(/\D/g, ''));

async function deborde(page) {
  return page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
}

(async () => {
  const navigateur = await chromium.launch();
  const journal = [];
  const page = await (await navigateur.newContext({ viewport: { width: 390, height: 860 } })).newPage();
  page.setDefaultTimeout(15000);
  const erreurs = [];
  page.on('pageerror', (e) => erreurs.push(e.message));

  await page.goto(BASE + '/connexion');
  await page.fill('#email', 'gerant.test@gngestion.com');
  await page.fill('#password', 'demo1234');
  await Promise.all([page.waitForURL((u) => !u.pathname.includes('connexion')), page.click('button:has-text("Se connecter")')]);

  // 1. Téléphone : deux produits, 20 000 GNF de transport répartis à la valeur
  await page.goto(BASE + '/approvisionnements/create');
  const quantites = [2, 4];
  for (const [i, p] of PRODUITS.entries()) {
    await page.fill('#choix', p.designation);
    await page.locator('#choix').dispatchEvent('change');
    const tr = page.locator(`tr[data-produit="${p.id}"]`);
    await tr.locator('.q').fill(String(quantites[i]));
    await tr.locator('.pau').fill(String(p.prix_achat));
  }
  await page.locator('#blocFrais summary').click();
  await page.locator('.frais-montant').first().fill('20 000');
  await expect(page.locator('#totalFrais')).toHaveText(/20\s000 GNF/);
  const apercu = [];
  for (const p of PRODUITS) {
    const t = await page.locator(`tr[data-produit="${p.id}"] .ligne-revient`).textContent();
    if (!t.includes('revient')) throw new Error('coût de revient non affiché : ' + t);
    apercu.push(gnf(t.split('/')[0]));
  }
  journal.push(`formulaire 390 ${await deborde(page)}px`);
  await page.screenshot({ path: __dirname + '/../../storage/logs/e2e-frais-formulaire-390.png', fullPage: true });
  await page.click('#valider');
  const oui = page.locator('[data-oui]');
  await oui.waitFor({ state: 'visible', timeout: 3000 }).then(() => oui.click()).catch(() => {});
  await page.waitForURL(/\/approvisionnements\/\d+$/);
  await expect(page.locator('#fraisApproche')).toContainText('20 000 GNF');

  // 2. Le coût de revient de la fiche (serveur) est celui annoncé dans le formulaire
  const lignes = page.locator('tbody tr');
  for (let i = 0; i < PRODUITS.length; i++) {
    const cout = gnf(await lignes.nth(i).locator('td').last().locator('strong').textContent());
    if (cout !== apercu[i]) throw new Error(`ligne ${i + 1} : serveur ${cout} ≠ aperçu ${apercu[i]}`);
  }
  await expect(page.locator('#depensesFrais')).toContainText('Transport');
  journal.push(`réception 390 ${await deborde(page)}px`);
  await page.setViewportSize({ width: 1100, height: 860 });
  journal.push(`réception 1100 ${await deborde(page)}px`);
  await page.screenshot({ path: __dirname + '/../../storage/logs/e2e-frais-reception-1100.png', fullPage: true });
  await page.goto(BASE + '/approvisionnements/create');
  journal.push(`formulaire 1100 ${await deborde(page)}px`);

  await navigateur.close();
  console.log(`OK coûts ${apercu.join(' / ')} · ` + journal.join(' · ') + (erreurs.length ? ' ; ERREURS JS : ' + erreurs.join(' | ') : ' ; aucune erreur JS'));
})().catch((e) => { console.error('ÉCHEC : ' + e.message.split('\n').slice(0, 4).join(' ')); process.exit(1); });
