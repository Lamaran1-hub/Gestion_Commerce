// À lancer UNIQUEMENT sur la copie de démonstration isolée (port 8012) : ce script ajoute un logo, une charge « salaire »,
// remet des avances et paie le salaire. Prérequis : gérant de test gerant.test@gngestion.com (demo1234), employée Awa Test,
// boutique en essai sans logo, caisse du gérant non clôturée aujourd'hui.
// Vérifie : le logo apparaît dès l'enregistrement (aperçu immédiat, menu, onglet), avances (plafond, bon à signer), net proposé
// au paiement du salaire et avances retenues. Téléphone (390 px) puis ordinateur (1100 px) ; aucun débordement, aucune erreur JS.
const { chromium, expect } = require(process.env.PLAYWRIGHT_TEST || '@playwright/test');
const BASE = process.env.BASE_URL || 'http://127.0.0.1:8012';
if (!(new URL(BASE).port === '8012') && process.env.E2E_COPIE_DE_TEST !== 'oui') {
  console.error('Refusé : ' + BASE + " n'est pas la copie de test (port 8012).");
  process.exit(1);
}
const deborde = (page) => page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
// Logo de test : carré PNG 2×2 rouge
const PNG = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAAFklEQVR4nGP4z8DAwMDAxMDAwMDAAAANHQEDasKb6QAAAABJRU5ErkJggg==', 'base64');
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

  // 1. Logo : aperçu immédiat, puis visible partout dès l'enregistrement (boutique en essai)
  etape = '1 logo';
  await page.goto(BASE + '/parametres');
  await expect(page.locator('#apercuLogo')).toBeHidden();
  await page.setInputFiles('#logo', { name: 'logo.png', mimeType: 'image/png', buffer: PNG });
  await expect(page.locator('#apercuLogo')).toBeVisible();
  await expect(page.locator('#texteLogo')).toContainText('Aperçu du nouveau logo');
  await page.click('button:has-text("Enregistrer les paramètres")');
  await confirmer();
  await expect(page.locator('.alert-success').first()).toContainText('Paramètres enregistrés');
  const src = await page.locator('img.barre-logo').first().getAttribute('src');
  if (!src.includes('/storage/boutiques/')) throw new Error('le menu ne montre pas le logo de la boutique : ' + src);
  const icone = await page.locator('link[rel="icon"]').getAttribute('href');
  if (!icone.includes('/storage/boutiques/')) throw new Error("l'onglet ne montre pas le logo : " + icone);
  const charge = await page.evaluate((u) => fetch(u).then((r) => r.status), src);
  if (charge !== 200) throw new Error('image du logo introuvable (' + charge + ')');
  journal.push(`paramètres 390 ${await deborde(page)}px`);

  // 2. Charge fixe « salaire » rattachée à Awa
  etape = '2 charge salaire';
  await page.goto(BASE + '/depenses');
  await page.locator('#charges summary').click();
  await page.fill('#cf_motif', 'Salaire Awa (test)');
  await page.fill('#cf_montant', '1500000');
  await page.fill('#cf_jour', '28');
  await page.selectOption('#cf_categorie', 'Salaires');
  await page.selectOption('#cf_employe', { label: 'Awa Test' });
  await page.click('#charges button:has-text("Ajouter la charge fixe")');
  await expect(page.locator('#charges')).toContainText('salaire de Awa');

  // 3. Avance : remise, bon à signer, plafond
  etape = '3 avance';
  await page.locator('#avances summary').click();
  await page.selectOption('#av_employe', { label: 'Awa Test' });
  await page.fill('#av_montant', '300000');
  await page.fill('#av_motif', 'Frais médicaux');
  await page.click('#avances button:has-text("Remettre l\'avance")');
  await expect(page.locator('#avances')).toContainText('reste à toucher');
  await expect(page.locator('#avances')).toContainText('1 200 000');
  await expect(page.locator('#imprimerBonAvance')).toBeVisible();
  const href = await page.locator('#imprimerBonAvance').getAttribute('href');
  const bon = await (await navigateur.contexts()[0].newPage());
  await bon.goto(href.replace('?imprimer=1', ''));
  await expect(bon.locator('body')).toContainText("BON D'AVANCE SUR SALAIRE");
  await expect(bon.locator('body')).toContainText('Frais médicaux');
  await expect(bon.locator('body')).toContainText('Signature employé');
  await bon.screenshot({ path: __dirname + '/../../storage/logs/e2e-bon-avance.png', fullPage: true });
  await bon.close();

  await page.locator('#avances summary').click();
  await page.selectOption('#av_employe', { label: 'Awa Test' });
  await page.fill('#av_montant', '2000000');
  await page.click('#avances button:has-text("Remettre l\'avance")');
  await expect(page.locator('.alert-danger, .alert-warning').first()).toContainText('il ne reste que 1 200 000');
  // L'avance refusée reste dans son formulaire, pas dans « Nouvelle dépense »
  await expect(page.locator('#montant')).toHaveValue('');
  await expect(page.locator('#av_montant')).not.toHaveValue('');
  journal.push(`dépenses 390 ${await deborde(page)}px`);
  await page.screenshot({ path: __dirname + '/../../storage/logs/e2e-avances-390.png', fullPage: true });

  // 4. Ordinateur : payer le salaire, le net est proposé, les avances sont retenues
  etape = '4 paiement salaire';
  await page.setViewportSize({ width: 1100, height: 860 });
  await page.goto(BASE + '/depenses');
  journal.push(`dépenses 1100 ${await deborde(page)}px`);
  const ligne = page.locator('#charges tr', { hasText: 'Salaire Awa (test)' }).first();
  const form = page.locator('#charges td.d-md-table-cell form', { has: page.locator('input[value*="Salaire Awa (test)"]') });
  await expect(form.locator('input[name="montant"]')).toHaveValue('1 200 000');
  await expect(form).toContainText("d'avance(s) : net à verser");
  await form.locator('button:has-text("Payer")').click();
  await confirmer();
  await expect(page.locator('.alert-success').first()).toContainText("300 000 GNF d'avances retenues");
  await expect(ligne).toContainText('payée');
  await expect(page.locator('#avances table')).toHaveCount(0);   // plus aucune avance à retenir
  await page.screenshot({ path: __dirname + '/../../storage/logs/e2e-avances-1100.png', fullPage: true });

  await navigateur.close();
  console.log('OK ' + journal.join(' · ') + (erreurs.length ? ' ; ERREURS JS : ' + erreurs.join(' | ') : ' ; aucune erreur JS'));
})().catch((e) => { console.error('ÉCHEC (' + etape + ') : ' + e.message.split('\n').slice(0, 4).join(' ')); process.exit(1); });
