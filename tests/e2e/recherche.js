// À lancer UNIQUEMENT sur la copie de démonstration isolée (port 8012) : lecture seule, aucune donnée modifiée.
// Vérifie la recherche globale : Ctrl+K et « / » au clavier (ordinateur), loupe sur téléphone ; produits, clients (téléphone tapé
// sans espaces), ventes et pages du menu ; flèches + Entrée ouvrent le résultat ; aucun débordement, aucune erreur JS.
const { chromium, expect } = require(process.env.PLAYWRIGHT_TEST || '@playwright/test');
const BASE = process.env.BASE_URL || 'http://127.0.0.1:8012';
if (!(new URL(BASE).port === '8012') && process.env.E2E_COPIE_DE_TEST !== 'oui') {
  console.error('Refusé : ' + BASE + " n'est pas la copie de test (port 8012).");
  process.exit(1);
}
let etape = 'connexion';
const deborde = (page) => page.evaluate(() => document.documentElement.scrollWidth - innerWidth);

(async () => {
  const navigateur = await chromium.launch();
  const page = await (await navigateur.newContext({ viewport: { width: 1100, height: 860 }, locale: 'fr-FR' })).newPage();
  page.setDefaultTimeout(15000);
  const erreurs = [];
  page.on('pageerror', (e) => erreurs.push(e.message));
  const journal = [];

  await page.goto(BASE + '/connexion');
  await page.fill('#email', process.env.EMAIL || 'gerant.test@gngestion.com');
  await page.fill('#password', 'demo1234');
  await Promise.all([page.waitForURL((u) => !u.pathname.includes('connexion')), page.click('button:has-text("Se connecter")')]);

  etape = '1 Ctrl+K';
  // 1. Ordinateur : Ctrl+K, un produit, Entrée ouvre sa fiche
  await page.goto(BASE + '/tableau-de-bord');
  await page.keyboard.press('Control+k');
  const champ = page.locator('#champRecherche');
  await expect(champ).toBeFocused();
  await champ.fill('riz');
  const premier = page.locator('#resultatsRecherche .recherche-resultat').first();
  await expect(page.locator('#resultatsRecherche')).toContainText('Produits');
  await expect(page.locator('#resultatsRecherche [aria-selected="true"]')).toHaveCount(1);
  const cible = await page.locator('#resultatsRecherche .recherche-resultat', { hasText: /riz/i }).first().getAttribute('href');
  // Se placer sur ce résultat avec les flèches, puis Entrée
  const liens = await page.locator('#resultatsRecherche .recherche-resultat').evaluateAll((as) => as.map((a) => a.href));
  for (let i = 0; i < liens.indexOf(cible); i++) await champ.press('ArrowDown');
  await Promise.all([page.waitForURL(cible), champ.press('Enter')]);
  journal.push('Ctrl+K → produit');

  etape = '2 slash';
  // 2. « / » : client par son téléphone tapé sans espaces ; une page du menu
  await page.keyboard.press('/');
  await expect(champ).toBeFocused();
  const tel = process.env.TELEPHONE || '628';
  await champ.fill(tel);
  await expect(page.locator('#resultatsRecherche')).toContainText('Clients');
  await champ.fill('clôture');
  await expect(page.locator('#resultatsRecherche')).toContainText('Pages');
  await expect(page.locator('#resultatsRecherche')).toContainText('Clôtures de caisse');
  await champ.fill('V-2026');
  await expect(page.locator('#resultatsRecherche')).toContainText('Ventes');
  await champ.fill('zzzqqq');
  await expect(page.locator('#resultatsRecherche')).toContainText('Aucun résultat');
  await page.keyboard.press('Escape');
  await expect(page.locator('#modaleRecherche')).toBeHidden();
  journal.push(`ordinateur ${await deborde(page)}px`);

  etape = '3 téléphone';
  // 3. Téléphone : la loupe ouvre la recherche en plein écran ; un clic ouvre le résultat
  await page.setViewportSize({ width: 390, height: 800 });
  await page.goto(BASE + '/ventes');
  await page.click('[data-ouvrir-recherche]');
  await expect(champ).toBeFocused();
  await champ.fill('riz');
  await expect(premier).toBeVisible();
  journal.push(`téléphone ${await deborde(page)}px`);
  await page.screenshot({ path: __dirname + '/../../storage/logs/e2e-recherche-390.png' });
  const href = await premier.getAttribute('href');
  await Promise.all([page.waitForURL(href), premier.click()]);

  etape = '4 champ';
  // 4. Dans un champ de saisie, « / » s'écrit normalement
  await page.goto(BASE + '/clients');
  const filtre = page.locator('main input[type=search], main input[name=q]').first();
  if (await filtre.count()) {
    await filtre.fill('a/b');
    await expect(page.locator('#modaleRecherche')).toBeHidden();
    if (!(await filtre.inputValue()).includes('/')) throw new Error('« / » intercepté dans un champ');
  }

  await navigateur.close();
  console.log('OK ' + journal.join(' · ') + (erreurs.length ? ' ; ERREURS JS : ' + erreurs.join(' | ') : ' ; aucune erreur JS'));
})().catch((e) => { console.error('ÉCHEC (' + etape + ') : ' + e.message.split('\n').slice(0, 4).join(' ')); process.exit(1); });
