// À lancer UNIQUEMENT sur la copie de démonstration isolée (port 8012) : lecture seule, aucune donnée modifiée.
// Vérifie l'affichage sur téléphone : rappels du tableau de bord regroupés (« À faire », dépliables), chiffre d'affaires visible
// dans le premier écran, listes trop larges affichées en cartes (valeurs étiquetées) ; sur ordinateur, tableaux classiques.
const { chromium, expect } = require(process.env.PLAYWRIGHT_TEST || '@playwright/test');
const BASE = process.env.BASE_URL || 'http://127.0.0.1:8012';
if (!(new URL(BASE).port === '8012') && process.env.E2E_COPIE_DE_TEST !== 'oui') {
  console.error('Refusé : ' + BASE + " n'est pas la copie de test (port 8012).");
  process.exit(1);
}
const PAGES = ['/ventes', '/produits', '/clients', '/depenses', '/approvisionnements', '/devis', '/fournisseurs', '/stock/mouvements', '/clotures'];
const deborde = (page) => page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
// Tableaux sans champ de saisie qui défilent encore sur le côté
const coupes = (page) => page.evaluate(() => [...document.querySelectorAll('.table-responsive')]
  .filter((e) => e.offsetParent && e.scrollWidth > e.clientWidth + 4 && !e.querySelector('tbody input:not([type=hidden]), tbody select')).length);

(async () => {
  const navigateur = await chromium.launch();
  const page = await (await navigateur.newContext({ viewport: { width: 360, height: 780 }, locale: 'fr-FR' })).newPage();
  page.setDefaultTimeout(15000);
  const erreurs = [];
  page.on('pageerror', (e) => erreurs.push(e.message));
  const journal = [];

  await page.goto(BASE + '/connexion');
  await page.fill('#email', process.env.EMAIL || 'demo@gngestion.com');
  await page.fill('#password', 'demo1234');
  await Promise.all([page.waitForURL((u) => !u.pathname.includes('connexion')), page.click('button:has-text("Se connecter")')]);

  // 1. Tableau de bord : rappels en liste compacte, chiffre d'affaires dans le premier écran
  await page.goto(BASE + '/tableau-de-bord');
  const aFaire = page.locator('#aFaire');
  if (await aFaire.count()) {
    const nb = Number(await aFaire.locator('h2 .badge').textContent());
    const visibles = () => aFaire.locator('.a-faire-liste > .alert:visible').count();
    if (nb > 3) {
      if (await visibles() !== 3) throw new Error('replié : ' + (await visibles()) + ' rappels visibles au lieu de 3');
      await aFaire.locator('.a-faire-plus').click();
      if (await visibles() !== nb) throw new Error('déplié : ' + (await visibles()) + ' rappels visibles au lieu de ' + nb);
      await expect(aFaire.locator('.a-faire-plus')).toHaveAttribute('aria-expanded', 'true');
      await aFaire.locator('.a-faire-plus').click();
    }
    journal.push(`${nb} rappel(s)`);
  }
  await page.evaluate(() => scrollTo(0, 0));
  const haut = await page.locator('.kpi-principal').evaluate((e) => e.getBoundingClientRect().top);
  if (haut > 780) throw new Error(`chiffre d'affaires à ${haut}px : hors du premier écran`);
  journal.push(`CA à ${Math.round(haut)}px`);
  if (await page.locator('.titre-haut').isVisible()) throw new Error('titre de la barre du haut en double sur téléphone');

  // 2. Listes : cartes sur téléphone, avec les valeurs étiquetées
  for (const p of PAGES) {
    await page.goto(BASE + p);
    if (await deborde(page) > 0) throw new Error(`${p} : la page déborde de ${await deborde(page)}px`);
    if (await coupes(page)) throw new Error(`${p} : ${await coupes(page)} tableau(x) coupé(s)`);
  }
  await page.goto(BASE + '/ventes');
  const carte = page.locator('table.en-cartes tbody tr').first();
  await expect(carte.locator('td[data-label="Total"]')).toContainText('GNF');
  await expect(carte.locator('td[data-label="État"]')).toBeVisible();
  const largeur = await carte.evaluate((tr) => tr.getBoundingClientRect().right);
  if (largeur > 360) throw new Error('carte plus large que l\'écran : ' + largeur);
  await page.screenshot({ path: __dirname + '/../../storage/logs/e2e-ventes-cartes-360.png', fullPage: false });

  // 3. Ordinateur : tableau classique, pas de cartes
  await page.setViewportSize({ width: 1100, height: 860 });
  await page.waitForTimeout(400);
  if (await page.locator('table.en-cartes').count()) throw new Error('cartes restées affichées sur ordinateur');
  await expect(page.locator('table thead').first()).toBeVisible();
  await page.goto(BASE + '/caisse');
  await expect(page.locator('.titre-haut')).toBeVisible();

  await navigateur.close();
  console.log('OK ' + journal.join(' · ') + ` · ${PAGES.length} listes sans débordement` + (erreurs.length ? ' ; ERREURS JS : ' + erreurs.join(' | ') : ' ; aucune erreur JS'));
})().catch((e) => { console.error('ÉCHEC : ' + e.message.split('\n').slice(0, 4).join(' ')); process.exit(1); });
