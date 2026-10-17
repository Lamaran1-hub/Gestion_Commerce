// À lancer UNIQUEMENT sur la copie de démonstration isolée (port 8012) : ce script change les paramètres, vend et clôture une caisse.
// Prérequis sur la copie : vendeur vendeur.test@gngestion.com / demo1234, code d'accord 2580 pour demo@gngestion.com.
// Vérifie dans le navigateur, sur téléphone et sur ordinateur : plafond du tiroir dans les paramètres, bandeau à la caisse,
// prélèvement confirmé par le code du responsable (code faux refusé), espèces attendues diminuées, rapport Z, aucun débordement.
const { chromium, expect } = require(process.env.PLAYWRIGHT_TEST || '@playwright/test');
const BASE = process.env.BASE_URL || 'http://127.0.0.1:8012';
if (!(new URL(BASE).port === '8012') && process.env.E2E_COPIE_DE_TEST !== 'oui') {
  console.error('Refusé : ' + BASE + " n'est pas la copie de test (port 8012).");
  process.exit(1);
}
const gnf = (t) => Number(String(t).replace(/\D/g, ''));
const PLAFOND = 1000;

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

async function plafond(navigateur, valeur) {
  const page = await connecter(navigateur, 1100, 'demo@gngestion.com');
  await page.goto(BASE + '/parametres');
  await page.fill('#plafond_tiroir', valeur);
  await page.click('button:has-text("Enregistrer les paramètres")');
  await confirmer(page).catch(() => {});
  await expect(page.locator('.alert').first()).toBeVisible();
  await expect(page.locator('#plafond_tiroir')).toHaveValue(valeur === '' ? '' : /\d/);
  await page.context().close();
}

async function parcours(navigateur, largeur, cloturer) {
  const journal = [];
  const page = await connecter(navigateur, largeur, 'vendeur.test@gngestion.com');

  // 1. Caisse : fond du matin si demandé, puis une vente en espèces
  await page.goto(BASE + '/caisse');
  if (await page.locator('#fondCaisse').isVisible()) {
    await page.fill('#fond_montant', '0');
    await page.locator('#fondCaisse button').click();
    await page.waitForLoadState();
  }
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

  // 2. Bandeau : le tiroir dépasse le plafond
  await page.goto(BASE + '/caisse');
  const bandeau = page.locator('#alertePlafondCaisse');
  await expect(bandeau).toBeVisible();
  const surplus = gnf(await bandeau.locator('strong').innerText());
  journal.push(`bandeau surplus ${surplus} GNF, caisse ${await deborde(page)}px`);
  await bandeau.locator('a:has-text("Faire un prélèvement")').click();
  await page.waitForURL(/\/caisse\/cloture/);
  await expect(page.locator('#alertePlafond')).toBeVisible();
  if (gnf(await page.locator('#prelevement_montant').inputValue()) !== surplus) throw new Error('montant proposé différent du surplus');
  const avant = Number(await page.locator('#theorique').getAttribute('data-valeur'));

  // 3. Code faux refusé, puis le bon code
  await page.fill('#prelevement_note', 'Mis au coffre (test)');
  await page.fill('#accordPrelevement input[name=code_accord]', '1111');
  await page.click('#formPrelevement button:has-text("Enregistrer le prélèvement")');
  await confirmer(page);
  await expect(page.locator('.alert-danger, .alert').first()).toContainText('incorrect');
  await page.fill('#prelevement_montant', String(surplus));
  await page.fill('#accordPrelevement input[name=code_accord]', '2580');
  await page.click('#formPrelevement button:has-text("Enregistrer le prélèvement")');
  await confirmer(page);
  await expect(page.locator('.alert').first()).toContainText('remis à');
  await expect(page.locator('#listePrelevements')).toContainText('Mis au coffre (test)');
  await expect(page.locator('#alertePlafond')).toHaveCount(0);
  await expect(page.locator('#prelevementsBilan')).toBeVisible();
  const apres = Number(await page.locator('#theorique').getAttribute('data-valeur'));
  if (avant - apres !== surplus) throw new Error(`espèces attendues ${avant} → ${apres}, prélevé ${surplus}`);
  if (await page.locator('#listePrelevements form').count()) throw new Error('le vendeur voit le bouton d\'annulation');
  journal.push(`attendu ${avant} → ${apres}, clôture ${await deborde(page)}px`);
  await page.locator('#prelevement').screenshot({ path: __dirname + `/../../storage/logs/e2e-prelevement-${largeur}.png` });
  await page.goto(BASE + '/caisse');
  await expect(page.locator('#alertePlafondCaisse')).toHaveCount(0);

  // 4. Clôture juste et rapport Z
  if (cloturer) {
    await page.goto(BASE + '/caisse/cloture');
    await page.fill('#especes_comptees', String(apres));
    await expect(page.locator('#ecart')).toContainText('Caisse juste');
    await page.click('#boutonCloturer');
    await confirmer(page);
    await page.waitForURL(/\/clotures\/\d+/);
    await expect(page.locator('#prelevementsZ')).toBeVisible();
    journal.push(`rapport Z « ${(await page.locator('#prelevementsZ').innerText()).replace(/\s+/g, ' ')} », ${await deborde(page)}px`);
    await page.screenshot({ path: __dirname + `/../../storage/logs/e2e-prelevement-z-${largeur}.png`, fullPage: true });
  }
  const erreurs = page.erreursJs;
  await page.context().close();
  return `${largeur}px : ${journal.join(' · ')}` + (erreurs.length ? ' ; ERREURS JS : ' + erreurs.join(' | ') : ' ; aucune erreur JS');
}

(async () => {
  const navigateur = await chromium.launch({ ...(process.env.CHROME_PATH ? { executablePath: process.env.CHROME_PATH } : {}), ...(process.env.E2E_VISIBLE ? { headless: false, slowMo: Number(process.env.E2E_VISIBLE) > 1 ? Number(process.env.E2E_VISIBLE) : 250, args: ['--start-maximized'] } : {}) });
  try {
    await plafond(navigateur, String(PLAFOND));
    console.log('OK ' + await parcours(navigateur, 390, false));
    console.log('OK ' + await parcours(navigateur, 1100, true));
  } finally {
    await plafond(navigateur, '');
    await navigateur.close();
  }
})().catch((e) => { console.error('ÉCHEC : ' + e.message.split('\n').slice(0, 4).join(' ')); process.exit(1); });
