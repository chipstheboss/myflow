// Follows the complete setup in Chrome on a phone-sized screen, against the running Docker services.
import { createHmac } from 'node:crypto';
import { mkdirSync } from 'node:fs';
import assert from 'node:assert/strict';
import { chromium } from 'playwright-core';

const base = process.env.BASE_URL ?? 'http://localhost:8080';
const run = Date.now().toString(36);
const results = new URL('./results/', import.meta.url);
mkdirSync(results, { recursive: true });

const browser = await chromium.launch({ channel: 'chrome' });
const context = await browser.newContext({
    baseURL: base, viewport: { width: 360, height: 740 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true, locale: 'fr-MA',
});
await context.grantPermissions(['clipboard-read', 'clipboard-write'], { origin: base });
const page = await context.newPage();
page.setDefaultTimeout(10_000);

const problems = [];
page.on('pageerror', (error) => problems.push(`script: ${error.message}`));
page.on('response', (response) => response.status() >= 400 && problems.push(`${response.status()} ${response.url()}`));

const tap = (name) => page.getByRole('button', { name, exact: true }).tap();
const see = (text) => page.getByText(text).first().waitFor();
const state = (value) => page.locator(`main [data-state="${value}"]`).first().waitFor();
let shots = 0;
async function check(name) {
    const { scroll, width, small } = await page.evaluate(() => ({
        scroll: document.documentElement.scrollWidth,
        width: innerWidth,
        small: [...document.querySelectorAll('main button, main a')]
            .filter((e) => e.offsetParent && e.getBoundingClientRect().height < 44).map((e) => e.textContent.trim()),
    }));
    assert.ok(scroll <= width, `${name}: wider than the screen`);
    assert.deepEqual(small, [], `${name}: too small to press`);
    await page.screenshot({ path: new URL(`${String(++shots).padStart(2, '0')}-${name}.png`, results).pathname.replace(/^\/([A-Z]:)/, '$1'), fullPage: true });
    console.log(`ok ${name}`);
}
async function sendOrder(address, key, number) {
    const body = JSON.stringify({
        number, customer: { name: 'Client Essai', phone: '+212600000000' }, city: 'Rabat', address: '1 rue de l’Exemple',
        total: '199.00', items: [{ name: 'Montre', quantity: 1, unit_price: '199.00' }],
    });
    const time = Math.floor(Date.now() / 1000);
    const signature = createHmac('sha256', key).update(`${time}.${body}`).digest('hex');
    const response = await fetch(address, {
        method: 'POST', body, headers: { 'Content-Type': 'application/json', 'X-MyFlow-Time': time, 'X-MyFlow-Signature': signature },
    });
    return response.status;
}

try {
    // Account
    await page.goto('/inscription');
    await tap('Créer mon compte');
    await see('Remplissez ce champ.');
    await check('inscription-erreur');
    const email = `vendeur-${run}@example.com`;
    await page.getByLabel('Votre nom').fill('Vendeur Essai');
    await page.getByLabel('Adresse e-mail').fill(email);
    await page.getByLabel('Mot de passe').fill('mot-de-passe-essai');
    await tap('Créer mon compte');

    // 1. Shop
    await see('Étape 1 sur 5');
    await page.getByLabel('Nom de la boutique').fill('Ellectroma Essai');
    await page.getByLabel('Ville').fill('Casablanca');
    await page.getByLabel('Téléphone').fill('123');
    await tap('Continuer');
    await see('Écrivez un numéro marocain');
    await check('boutique-erreur');
    await page.getByLabel('Téléphone').fill('06 00 00 00 00');
    await tap('Continuer');
    await see('Étape 2 sur 5');

    // Leave, log out, and come back to the same step
    await page.getByRole('link', { name: 'Continuer plus tard' }).tap();
    await see('Vous en êtes à l’étape 2 sur 5');
    await check('accueil-reprendre');
    await tap('Se déconnecter');
    await page.getByLabel('Adresse e-mail').fill(email);
    await page.getByLabel('Mot de passe').fill('mot-de-passe-essai');
    await tap('Se connecter');
    await see('Étape 2 sur 5');

    // 2. Ellectroma
    await tap('Créer ma clé secrète');
    const address = await page.getByLabel('Adresse', { exact: true }).inputValue();
    const oldKey = await page.getByLabel('Clé secrète', { exact: true }).inputValue();
    await tap('Copier : Clé secrète');
    assert.equal(await page.evaluate(() => navigator.clipboard.readText()), oldKey);
    await state('none');
    await check('ellectroma-cle');
    await tap('Vérifier la connexion');
    await see('Nous attendons votre commande d’essai…');
    await check('ellectroma-attente');
    assert.equal(await sendOrder(address, 'mauvaise-cle', `EL-${run}`), 401);
    await state('problem');
    await see('Créez une nouvelle clé, puis collez-la dans votre boutique.');
    await check('ellectroma-probleme');
    await page.getByRole('button', { name: 'Créer une nouvelle clé' }).waitFor();
    await page.reload();
    await see('la clé reste cachée');
    assert.ok(!(await page.content()).includes(oldKey), 'the key is shown again');
    await tap('Créer une nouvelle clé');
    const key = await page.getByLabel('Clé secrète', { exact: true }).inputValue();
    assert.notEqual(key, oldKey);
    await tap('Vérifier la connexion');
    await see('Nous attendons votre commande d’essai…');
    assert.equal(await sendOrder(address, oldKey, `EL-${run}`), 401);
    await state('problem');
    await tap('Vérifier la connexion');
    assert.equal(await sendOrder(address, key, `EL-${run}`), 201);
    await state('connected');
    await see(`Commande EL-${run} reçue`);
    await check('ellectroma-connectee');
    await tap('Continuer');

    // 3. Ozon Express
    await see('Étape 3 sur 5');
    await state('none');
    await tap('Je le ferai plus tard');

    // 4. Automation
    await see('Étape 4 sur 5');
    assert.ok(await page.getByRole('radio', { name: /Confirmer puis expédier/ }).isChecked());
    assert.equal(await page.getByRole('radio').count(), 3);
    // Ozon Express was skipped, so it has no tick
    assert.equal(await page.getByRole('link', { name: '3. Ozon Express' }).textContent(), '3');
    await check('automatisation');
    await tap('Continuer');

    // 5. Test, which asks for the missing courier
    await see('Étape 5 sur 5');
    await tap('Créer une commande d’essai');
    await see('Que répond le client ?');
    await see('249,00 DH');
    await check('essai-question');
    await tap('Oui, il confirme');
    await see('L’essai est terminé.');
    await see('connectez d’abord Ozon Express');
    await check('essai-livreur-manquant');
    await page.getByRole('link', { name: 'Connecter Ozon Express' }).tap();

    await see('Étape 3 sur 5');
    await page.getByLabel('Clé Ozon Express').fill('REFUS');
    await tap('Vérifier');
    await state('problem');
    await check('ozon-probleme');
    const courierKey = `fausse-cle-ozon-${run}-FIN9`;
    await page.getByLabel('Clé Ozon Express').fill(courierKey);
    await tap('Vérifier');
    await state('connected');
    await see('n’a pas été contacté');
    assert.equal(await page.getByLabel('Clé Ozon Express').inputValue(), '');
    await page.reload();
    assert.ok(!(await page.content()).includes(courierKey), 'the courier key is shown again');
    await check('ozon-connecte');
    await tap('Continuer');
    await see('Étape 4 sur 5');
    await tap('Continuer');

    // Test again, then turn it on
    await see('Étape 5 sur 5');
    await tap('Recommencer l’essai');
    await tap('Oui, il confirme');
    await see('Suivi : TEST-');
    await check('essai-termine');
    await tap('Activer l’automatisation');
    await see('Votre automatisation est activée.');
    await check('accueil-active');

    // The automation is really on: a new order from the store is handled by the worker
    assert.equal(await sendOrder(address, key, `EL-${run}-2`), 201);
    await assert.doesNotReject(async () => {
        for (let i = 0; i < 10; i++) {
            await page.reload();
            if (await page.getByText('En attente de réponse').count()) return;
            await page.waitForTimeout(500);
        }
        throw new Error('the worker did not run the automation');
    });
    await check('accueil-nouvelle-commande');

    assert.deepEqual(problems, []);
    // Fake keys, printed so the logs can be searched for them
    console.log(`KEYS ${oldKey} ${key} ${courierKey}`);
    console.log('PASS');
} catch (error) {
    await page.screenshot({ path: new URL('failure.png', results).pathname.replace(/^\/([A-Z]:)/, '$1'), fullPage: true });
    console.error(problems);
    throw error;
} finally {
    await browser.close();
}
