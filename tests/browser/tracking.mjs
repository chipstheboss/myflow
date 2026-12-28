// The seller's daily screens in Chrome: Suivi, one order and Accueil. On a phone and on a computer, each with 1,000 fake orders,
// and a parcel whose creation got no answer, through the real worker.
import assert from 'node:assert/strict';
import { execFile } from 'node:child_process';
import { promisify } from 'node:util';
import { chromium } from 'playwright-core';
import { check } from './check.mjs';

const base = process.env.BASE_URL ?? 'http://localhost:8080';
const browser = await chromium.launch({ channel: 'chrome' });

async function open(name, options) {
    const page = await (await browser.newContext({ baseURL: base, deviceScaleFactor: 2, reducedMotion: 'reduce', ...options })).newPage();
    page.setDefaultTimeout(15_000);
    page.on('pageerror', (error) => { throw error; });
    const email = `${name}-${Date.now()}@example.com`;
    await page.goto('/inscription');
    await page.getByLabel('Votre nom').fill('Vendeur Essai');
    await page.getByLabel('Adresse e-mail').fill(email);
    await page.getByLabel('Mot de passe').fill('mot-de-passe-essai');
    await page.getByLabel('Mot de passe').press('Enter');
    await page.getByRole('heading', { name: 'Ce que vous pouvez faire' }).waitFor();
    return { page, email };
}
// Never blocks: the other scenarios run at the same time, and their timers would run out.
const run = promisify(execFile);
/** The company stops answering after it was connected: nothing on the screens can do that. */
const breakCompany = (email) => run('docker', ['compose', 'exec', '-T', 'app', 'php', 'artisan', 'tinker', '--execute',
    `app(App\\Support\\Tenant::class)->run(App\\Models\\Seller::where('email', '${email}')->sole()->id, fn () => App\\Models\\Connection::courier('demo_b')->update(['credentials' => ['key' => 'PANNE', 'customer_number' => '4210']]));`],
{ cwd: new URL('../..', import.meta.url) });
const fill = (email) => run('docker', ['compose', 'exec', '-T', 'app', 'php', 'artisan', 'demo:orders', email, '1000'], { cwd: new URL('../..', import.meta.url) });

/** How long the server takes, seen from the browser. */
async function speed(page, address) {
    const times = [];
    for (let i = 0; i < 5; i++) {
        await page.goto(address);
        times.push(await page.evaluate(() => performance.getEntriesByType('navigation')[0].responseEnd));
    }
    const middle = times.sort((a, b) => a - b)[2];
    assert.ok(middle < 1500, `${address} takes ${middle} ms`);
    console.log(`speed with 1000 orders ${address}: ${Math.round(middle)} ms`);
}

async function phone() {
    const width = 375;
    const { page, email } = await open('suivi-tel', { viewport: { width, height: 780 }, hasTouch: true, isMobile: true });
    const shot = (name) => check(page, name, width, 'suivi');
    await fill(email);

    await page.goto('/suivi');
    await page.getByText('1 000 commandes').waitFor();
    assert.equal(await page.locator('[data-cards] > li').count(), 20);
    assert.ok(!(await page.locator('[data-table]').isVisible()), 'cards on a phone');
    await shot('liste');
    await page.locator('[data-stages] button', { hasText: 'En attente de réponse' }).tap();
    await page.waitForURL(/etape=attente/);
    await page.waitForFunction(() => [...document.querySelectorAll('[data-cards] [data-status]')].every((e) => ['awaiting_reply', 'to_call'].includes(e.dataset.status)));
    await page.locator('[data-stages] button', { hasText: 'Toutes' }).tap();
    await page.getByText('1 000 commandes').waitFor();
    await page.getByRole('button', { name: 'Par étape' }).tap();
    await page.locator('[data-board]').waitFor();
    assert.equal(await page.locator('[data-stage]').count(), 6);
    await shot('etapes');
    await page.getByRole('button', { name: 'Liste' }).tap();
    await page.locator('[data-cards]').waitFor();
    await page.getByRole('button', { name: 'Suivant' }).tap();
    await page.getByText('Page 2 sur 50').waitFor();
    await page.getByLabel('Chercher une commande').fill('helene');
    await page.getByText('125 commandes').waitFor();
    await page.getByLabel('Chercher une commande').fill('');
    await page.getByText('1 000 commandes').waitFor();
    await page.locator('summary', { hasText: 'Filtrer' }).tap();
    for (const [status, words] of [['returned', 'Retournée'], ['cancelled', 'Annulée'], ['refused', 'Livraison échouée']]) {
        await page.getByLabel('Statut').selectOption(status);
        await page.locator(`[data-cards] [data-status=${status}]`).first().waitFor();
        await page.waitForFunction((s) => [...document.querySelectorAll('[data-cards] [data-status]')].every((e) => e.dataset.status === s), status);
        assert.match(await page.locator(`[data-cards] [data-status=${status}]`).first().innerText(), new RegExp(words));
        await shot(`fin-${status}`);
    }
    await page.getByLabel('Chercher une commande').fill('personne');
    await page.getByText('Aucune commande trouvée').waitFor();
    await shot('rien');
    await page.getByRole('button', { name: 'Tout effacer' }).tap();
    await page.getByText('1 000 commandes').waitFor();

    // Money, from the results to the list
    await page.goto('/');
    await shot('accueil');
    await page.getByRole('link', { name: 'Voir tous mes résultats' }).tap();
    await page.waitForURL(/resultats/);
    await shot('resultats');
    const due = await page.locator('[data-cash]').innerText();
    await page.getByRole('link', { name: 'Voir et noter l’argent reçu' }).tap();
    await page.getByRole('button', { name: /J’ai reçu l’argent/ }).first().tap();
    await page.getByText('l’argent est noté comme reçu').waitFor();
    await page.goto('/resultats');
    assert.notEqual(await page.locator('[data-cash]').innerText(), due);

    await page.goto('/suivi?statut=returned');
    await page.locator('[data-cards] a').first().tap();
    await page.getByRole('heading', { name: 'Parcours de la commande' }).waitFor();
    await shot('commande-retournee');
    await speed(page, '/suivi');
    await speed(page, '/?periode=tout');
    console.log('ok phone');
}

async function computer() {
    const width = 1280;
    const { page, email } = await open('suivi-ordi', { viewport: { width, height: 900 } });
    const shot = (name) => check(page, name, width, 'suivi');
    await fill(email);
    await page.goto('/suivi');
    await page.locator('[data-table]').waitFor();
    assert.ok(!(await page.locator('[data-cards]').isVisible()), 'a table on a computer');
    assert.equal(await page.locator('[data-table] tbody tr').count(), 20);
    await shot('tableau');
    // The board: from one column to all its orders
    for (const size of [1440, 1280, 768]) {
        await page.setViewportSize({ width: size, height: 900 });
        await page.goto('/suivi?vue=etapes');
        await page.locator('[data-board]').waitFor();
        await check(page, 'etapes', size, 'suivi');
    }
    await page.locator('[data-stage=livree]').getByRole('button', { name: /^Voir les/ }).click();
    await page.waitForURL(/etape=livree/);
    await page.goto('/suivi');
    await page.setViewportSize({ width: 1440, height: 900 });
    await check(page, 'tableau', 1440, 'suivi');
    await page.goto('/');
    await check(page, 'accueil', 1440, 'suivi');
    await page.setViewportSize({ width: 768, height: 1024 });
    await check(page, 'accueil', 768, 'suivi');
    await page.goto('/suivi');
    await page.setViewportSize({ width: 1024, height: 800 });
    await check(page, 'tableau', 1024, 'suivi');
    await page.setViewportSize({ width: 768, height: 1024 });
    await check(page, 'tableau', 768, 'suivi');
    await page.setViewportSize({ width, height: 900 });
    // The filters stay in the address, for the "back" button
    await page.locator('summary', { hasText: 'Filtrer' }).click();
    await page.getByLabel('Ville').selectOption('fes');
    await page.getByLabel('Livreur').selectOption('demo_b');
    await page.waitForURL(/ville=fes.*livreur=demo_b/);
    await page.locator('[data-table] a').first().click();
    await page.getByRole('heading', { name: /^Commande FAUX-/ }).waitFor();
    await page.goBack();
    await page.waitForFunction(() => document.querySelector('#ville')?.value === 'fes');
    await page.goto('/');
    await shot('accueil');
    await page.goto('/resultats');
    await page.getByRole('link', { name: '7 jours' }).click();
    await page.waitForURL(/periode=7/);
    await page.getByText('Pas encore de données').first().waitFor();
    console.log('ok computer');
}

/** The parcel is created by the company, which never answers. It must be found, not created again. */
async function retry() {
    const width = 375;
    const { page, email } = await open('suivi-reprise', { viewport: { width, height: 812 }, hasTouch: true, isMobile: true });
    const tap = (name) => page.getByRole('button', { name, exact: true }).first().tap();
    const shot = (name) => check(page, name, width, 'suivi');
    const connect = async (key, state) => {
        await page.goto('/reglages/livreurs/connecter');
        await page.getByRole('button', { name: /Livreur Démo B/ }).tap();
        // Already connected the second time: the form opens only when asked
        const replace = page.getByRole('button', { name: 'Remplacer mes accès' });
        await replace.or(page.getByLabel('Clé Livreur Démo B')).waitFor();
        if (await replace.isVisible()) await tap('Remplacer mes accès');
        await page.getByLabel('Clé Livreur Démo B').fill(key);
        await page.getByLabel('Numéro client').fill('4210');
        await tap('Vérifier');
        await page.locator(`[data-state=${state}]`).waitFor();
    };
    await page.getByRole('link', { name: 'Commencer' }).click();
    await page.getByLabel('Nom de la boutique').fill('Boutique Essai');
    await page.getByLabel('Ville').fill('Rabat');
    await page.getByLabel('Téléphone').fill('06 00 00 00 00');
    await tap('Continuer');
    await page.getByRole('button', { name: /Mon propre site/ }).tap();
    await page.getByLabel('Clé secrète', { exact: true }).waitFor();
    await connect('fausse-cle-b-1234', 'connected');
    // The simulated company writes Casablanca its own way
    await page.goto('/automatisations/nouvelle');
    await page.getByRole('button', { name: /^Confirmer puis expédier/ }).tap();
    await tap('Activer');
    await page.getByText('est activée.').waitFor();
    await page.goto('/demonstration');
    await page.getByRole('button', { name: 'Créer une fausse commande' }).tap();
    await page.getByText(/ESSAI-/).first().waitFor();
    await page.goto('/suivi');
    await page.locator('[data-cards] a').first().tap();
    await page.getByText('Attend la réponse du client.').waitFor();
    await shot('commande-attente');
    const address = page.url();

    // The seller confirms by phone
    await tap('Confirmer la commande');
    await page.getByRole('dialog', { name: 'Le client a dit oui' }).waitFor();
    await tap('Oui, confirmer');
    await page.getByRole('link', { name: 'Choisir la ville' }).waitFor();
    await shot('commande-ville');
    await breakCompany(email);
    await page.goto('/reglages/villes');
    await page.getByLabel('Le nom chez Livreur Démo B').selectOption({ label: 'CASA' });
    await page.getByRole('button', { name: /Enregistrer Casablanca/ }).tap();
    await page.getByText('Casablanca est reconnue.').waitFor();
    await page.goto(address);
    await page.getByText('Nous demandons d’abord à Livreur Démo B').waitFor();
    await shot('colis-incertain');
    await page.goto('/');
    await page.getByText('Colis à vérifier').waitFor();
    await shot('a-traiter');
    await connect('fausse-cle-b-1234', 'connected');
    await page.goto(address);
    await tap('Réessayer');
    await page.getByText('Le colis existait déjà chez Livreur Démo B.').waitFor();
    await page.locator('[data-status=parcel_created]').waitFor();
    await shot('colis-retrouve');
    // One parcel only at the company
    await page.goto('/demonstration');
    assert.equal(await page.getByRole('button', { name: 'Passer à «\u00a0Ramassé' }).count(), 1);
    console.log('ok a parcel without an answer is found, not created twice');
}

try {
    await Promise.all([phone, computer, retry].map((scenario) => scenario().catch(async (error) => {
        await Promise.all(browser.contexts().flatMap((c) => c.pages()).map((p, i) => p.screenshot({ path: `results/suivi-echec-${i}.png` }).catch(() => {})));
        throw error;
    })));
    console.log('PASS');
} finally {
    await browser.close();
}
