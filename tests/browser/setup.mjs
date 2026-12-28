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

/** The shortest complete path, with every press counted by the page itself. A new press must be worth it. */
async function shortest() {
    const page = await (await browser.newContext({ baseURL: base, viewport: { width: 360, height: 740 }, isMobile: true, hasTouch: true, locale: 'fr-MA' })).newPage();
    page.setDefaultTimeout(10_000);
    page.on('pageerror', (error) => problems.push(`script: ${error.message}`));
    const tap = (name) => page.getByRole('button', { name }).first().tap();
    const step = (number) => page.getByText(`Étape ${number} sur 5`).waitFor();
    await page.goto('/inscription');
    await page.getByLabel('Votre nom').fill('Vendeur Essai');
    await page.getByLabel('Adresse e-mail').fill(`court-${run}@example.com`);
    await page.getByLabel('Mot de passe').fill('mot-de-passe-essai');
    await tap('Créer mon compte');
    await page.getByRole('link', { name: 'Commencer' }).click();
    await step(1);

    const presses = [];
    await page.exposeBinding('pressed', (_, name) => presses.push(name));
    await page.addInitScript(() => addEventListener('click', (e) => {
        const target = e.isTrusted && e.target.closest('button, a, label, summary');
        if (target) window.pressed((target.getAttribute('aria-label') ?? target.textContent).trim().replace(/\s+/g, ' ').slice(0, 40));
    }, true));
    await page.reload();
    await page.getByLabel('Nom de la boutique').fill('Boutique Essai');
    await page.getByLabel('Ville').fill('Rabat');
    await page.getByLabel('Téléphone').fill('06 00 00 00 00');
    await tap('Continuer');
    await step(2);
    await tap(/Mon propre site/);
    await tap('Copier : Adresse');
    await tap('Copier : Clé secrète');
    const [address, key] = [await page.getByLabel('Adresse', { exact: true }).inputValue(), await page.getByLabel('Clé secrète', { exact: true }).inputValue()];
    await tap('Vérifier la connexion');
    await page.getByText('Nous attendons votre commande').waitFor();
    assert.equal(await sendOrder(address, key, `ELC-${run}`), 201);
    await step(3);
    await tap(/Livreur Démo A/);
    await page.getByLabel('Clé Livreur Démo A').fill('fausse-cle-courte-1234');
    await tap('Vérifier');
    await step(4);
    await tap('Continuer');
    await step(5);
    await tap('Oui, il confirme');
    await tap('Activer l’automatisation');
    await page.locator('[data-success]').waitFor();
    console.log(`ok ${presses.length} presses from the first step to the success screen: ${presses.join(' > ')}`);
    assert.equal(presses.length, 10);
}

try {
    // Account
    await page.goto('/inscription');
    await tap('Créer mon compte');
    await see('Ce champ est vide.');
    await check('inscription-erreur');
    const email = `vendeur-${run}@example.com`;
    await page.getByLabel('Votre nom').fill('Vendeur Essai');
    await page.getByLabel('Adresse e-mail').fill(email);
    await page.getByLabel('Mot de passe').fill('mot-de-passe-essai');
    await tap('Créer mon compte');

    // Accueil first, with everything the seller can do
    await see('Ce que vous pouvez faire');
    await check('accueil-nouveau');
    await page.getByRole('link', { name: 'Commencer' }).tap();

    // 1. Shop
    await see('Étape 1 sur 5');
    await page.getByLabel('Nom de la boutique').fill('Ellectroma Essai');
    await page.getByLabel('Ville').fill('Casablanca');
    await page.getByLabel('Téléphone').fill('123');
    await tap('Continuer');
    await see('Ce numéro n’est pas marocain.');
    await check('boutique-erreur');
    await page.getByLabel('Téléphone').fill('06 00 00 00 00');
    await tap('Continuer');
    await see('Étape 2 sur 5');

    // Choosing another way changes nothing else. The key is shown when the store is chosen.
    await see('D’où viennent vos commandes ?');
    await check('boutique-choix');
    await page.getByRole('button', { name: /Mon propre site/ }).tap();
    await page.getByLabel('Clé secrète', { exact: true }).waitFor();
    await tap('Choisir une autre façon');
    await page.getByRole('button', { name: /Mon propre site/ }).tap();
    await page.getByLabel('Clé secrète', { exact: true }).waitFor();

    // Leave, log out, and come back to the same step. The key was shown, so it is now hidden.
    await page.getByRole('link', { name: 'Continuer plus tard' }).tap();
    await see('Vous en êtes à l’étape 2 sur 5');
    await check('accueil-reprendre');
    await tap('Plus');
    await tap('Se déconnecter');
    await page.getByLabel('Adresse e-mail').fill(email);
    await page.getByLabel('Mot de passe').fill('mot-de-passe-essai');
    await tap('Se connecter');
    await page.getByRole('link', { name: 'Reprendre' }).tap();
    await see('Étape 2 sur 5');

    // 2. The store
    await see('la clé reste cachée');
    await tap('Créer une nouvelle clé');
    await page.getByRole('dialog').getByRole('button', { name: 'Créer une nouvelle clé' }).tap();
    const address = await page.getByLabel('Adresse', { exact: true }).inputValue();
    const oldKey = await page.getByLabel('Clé secrète', { exact: true }).inputValue();
    for (const [name, value] of [['Adresse', address], ['Clé secrète', oldKey]]) {
        await tap(`Copier : ${name}`);
        assert.equal(await page.evaluate(() => navigator.clipboard.readText()), value);
    }
    await state('none');
    await check('boutique-cle');
    await tap('Vérifier la connexion');
    await see('Nous attendons votre commande d’essai…');
    await check('boutique-attente');
    assert.equal(await sendOrder(address, 'mauvaise-cle', `EL-${run}`), 401);
    await state('problem');
    await see('Créez une nouvelle clé, puis collez-la dans votre boutique.');
    await check('boutique-probleme');
    await page.getByRole('button', { name: 'Créer une nouvelle clé' }).waitFor();
    await page.reload();
    await see('la clé reste cachée');
    assert.ok(!(await page.content()).includes(oldKey), 'the key is shown again');
    await tap('Créer une nouvelle clé');
    await see('L’ancienne clé ne marchera plus.');
    await check('boutique-nouvelle-cle');
    await page.getByRole('dialog').getByRole('button', { name: 'Créer une nouvelle clé' }).tap();
    await page.getByLabel('Clé secrète', { exact: true }).waitFor();
    const key = await page.getByLabel('Clé secrète', { exact: true }).inputValue();
    assert.notEqual(key, oldKey);
    await tap('Vérifier la connexion');
    await see('Nous attendons votre commande d’essai…');
    assert.equal(await sendOrder(address, oldKey, `EL-${run}`), 401);
    await state('problem');
    await tap('Vérifier la connexion');
    assert.equal(await sendOrder(address, key, `EL-${run}`), 201);

    // 3. Opened by the good news. Delivery company: search, ask for a missing one, then skip
    await see('Étape 3 sur 5');
    await see('Ellectroma Essai est connectée.');
    await page.getByRole('button', { name: /Livreur Démo A/ }).waitFor();
    assert.equal(await page.locator('input[type=password]').count(), 0, 'no field before choosing');
    await check('livreur-liste');
    await page.getByLabel('Chercher votre société').fill('demo b');
    await page.getByRole('button', { name: /Livreur Démo A/ }).waitFor({ state: 'detached' });
    await page.getByLabel('Chercher votre société').fill('Rapide Essai');
    await see('Aucune société ne correspond');
    await tap('Ma société n’est pas dans la liste');
    assert.equal(await page.getByLabel('Nom de la société').inputValue(), 'Rapide Essai');
    await check('livreur-absent');
    await tap('Envoyer ma demande');
    await see('Votre demande pour Rapide Essai est enregistrée.');
    await check('livreur-demande');
    await tap('Je le ferai plus tard');

    // 4. Automation
    await see('Étape 4 sur 5');
    assert.ok(await page.getByRole('radio', { name: /Confirmer puis expédier/ }).isChecked());
    assert.equal(await page.getByRole('radio').count(), 3);
    // The courier was skipped, so it has no tick
    assert.equal(await page.getByRole('link', { name: '3. Livreur' }).textContent().then((text) => text.trim()), '3');
    await check('automatisation');
    await tap('Continuer');

    // 5. Test, which asks for the missing courier
    await see('Étape 5 sur 5');
    await see('Que répond le client ?');
    await see('249,00 DH');
    await check('essai-question');
    await tap('Oui, il confirme');
    await see('L’essai est terminé.');
    await see('connectez d’abord un livreur');
    await check('essai-livreur-manquant');
    await page.getByRole('link', { name: 'Connecter un livreur' }).tap();

    await see('Étape 3 sur 5');
    await page.getByRole('button', { name: /Livreur Démo A/ }).tap();
    await page.getByLabel('Clé Livreur Démo A').fill('REFUS');
    await check('livreur-champs');
    await tap('Vérifier');
    await state('problem');
    await check('livreur-probleme');
    const courierKey = `fausse-cle-livreur-${run}-FIN9`;
    await page.getByLabel('Clé Livreur Démo A').fill(courierKey);
    await tap('Vérifier');

    // Straight back to the finished test: nothing to do twice
    await see('Livreur Démo A est connecté.');
    await see('aucune entreprise n’a été contactée');
    await see('Étape 5 sur 5');
    await check('essai-termine');
    await tap('Activer l’automatisation');
    await page.locator('[data-success]').waitFor();
    await see('elle s’occupe maintenant de chaque nouvelle commande');
    await check('succes');
    await page.getByRole('link', { name: 'Aller à l’accueil' }).tap();

    // The settings: the key is half hidden, then replaced, and the company disconnected and connected again
    await page.getByRole('link', { name: 'Connexions' }).tap();
    await page.getByRole('link', { name: 'Gérer Livreur Démo A' }).waitFor();
    await check('reglages');
    await page.getByRole('link', { name: 'Gérer Livreur Démo A' }).tap();
    await see('••••FIN9');
    assert.ok(!(await page.content()).includes(courierKey), 'the courier key is shown again');
    await check('livreur-gerer');
    await tap('Remplacer mes accès');
    const newCourierKey = `fausse-cle-livreur-${run}-NEUF`;
    await page.getByLabel('Clé Livreur Démo A').fill(newCourierKey);
    await tap('Vérifier');
    await see('••••NEUF');
    await tap('Déconnecter');
    await see('Les colis déjà créés restent dans votre suivi');
    await check('livreur-deconnecter');
    await tap('Oui, déconnecter');
    await see('Livreur Démo A est déconnecté.');
    await check('reglages-deconnecte');
    // Connected again from Connexions itself: paste, choose, save
    await page.getByLabel('Clé de votre livreur').fill(newCourierKey);
    await page.getByLabel('Votre société de livraison').selectOption('demo_a');
    await page.getByLabel('Clé Livreur Démo A').waitFor();
    assert.equal(await page.getByLabel('Clé Livreur Démo A').inputValue(), newCourierKey, 'the key pasted first is lost');
    await check('connexions-livreur-cle');
    await tap('Enregistrer');
    await see('Habituel');
    await see('••••NEUF');
    await page.goto('/');

    // The automation is really on: a new order from the store is handled by the worker
    assert.equal(await sendOrder(address, key, `EL-${run}-2`), 201);
    await page.reload();
    await check('accueil-nouvelle-commande');
    // The page gives the time in Morocco. Customers receive nothing from 21:00 to 09:00: the message waits for the morning.
    await page.getByRole('listitem').filter({ hasText: `EL-${run}-2` }).getByRole('link').first().click();
    const hour = Number((await page.getByText(/\d{2}:\d{2} : Commande reçue/).first().innerText()).match(/(\d{2}):\d{2} :/)[1]);
    await see(hour >= 21 || hour < 9 ? /La suite est prévue le .* à 09:00/ : 'Attend la réponse du client.');
    console.log(`ok a store order at ${hour} h in Morocco`);

    await shortest();
    assert.deepEqual(problems, []);
    // Fake keys, printed so the logs can be searched for them
    console.log(`KEYS ${oldKey} ${key} ${courierKey} ${newCourierKey}`);
    console.log('PASS');
} catch (error) {
    await page.screenshot({ path: new URL('failure.png', results).pathname.replace(/^\/([A-Z]:)/, '$1'), fullPage: true });
    console.error(problems);
    throw error;
} finally {
    await browser.close();
}
