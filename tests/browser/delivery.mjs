// Follows fake orders with both simulated companies, through the real worker, scheduler and web service.
// Company A sends its news. Company B is asked every minute, so this takes about two minutes.
import assert from 'node:assert/strict';
import { chromium } from 'playwright-core';
import { check } from './check.mjs';

const base = process.env.BASE_URL ?? 'http://localhost:8080';
const browser = await chromium.launch({ channel: 'chrome' });
const page = await (await browser.newContext({ baseURL: base, viewport: { width: 375, height: 812 }, deviceScaleFactor: 2, hasTouch: true, isMobile: true })).newPage();
page.setDefaultTimeout(10_000);
const tap = (name) => page.getByRole('button', { name, exact: true }).first().tap();
// A plain form: wait for the new page
const submit = (button) => Promise.all([page.waitForEvent('load'), button.tap()]);
const named = (name) => page.getByRole('button', { name }).first();
const see = (text) => page.getByText(text).first().waitFor();
const shot = (name) => check(page, name, 375, 'livraison');

/** Reload until the background services have done their part. */
async function until(text, seconds) {
    for (const end = Date.now() + seconds * 1000; Date.now() < end; await page.waitForTimeout(500)) {
        await page.reload();
        if (await page.getByText(text).count()) return;
    }
    throw new Error(`never saw: ${text}`);
}
async function connect(name, fields) {
    await page.goto('/reglages/livreurs/connecter');
    await page.getByRole('button', { name: new RegExp(name) }).tap();
    for (const [label, value] of Object.entries(fields)) await page.getByLabel(label).fill(value);
    await tap('Vérifier');
    await page.locator('[data-state=connected]').waitFor();
    for (const value of Object.values(fields)) assert.ok(!(await page.content()).includes(value), 'the access details stay in the page');
}

try {
    await page.goto('/inscription');
    await page.getByLabel('Votre nom').fill('Vendeur Essai');
    await page.getByLabel('Adresse e-mail').fill(`livraison-${Date.now()}@example.com`);
    await page.getByLabel('Mot de passe').fill('mot-de-passe-essai');
    await tap('Créer mon compte');
    await page.getByRole('link', { name: 'Commencer' }).click();
    await page.getByLabel('Nom de la boutique').fill('Boutique Essai');
    await page.getByLabel('Ville').fill('Rabat');
    await page.getByLabel('Téléphone').fill('06 00 00 00 00');
    await tap('Continuer');
    await named(/Mon propre site/).tap();
    await page.getByLabel('Clé secrète', { exact: true }).waitFor();
    await tap('Je le ferai plus tard');
    await see('Étape 3 sur 5');
    await connect('Livreur Démo A', { 'Clé Livreur Démo A': 'fausse-cle-a-1234' });
    await shot('livreur-a');
    for (const name of ['Confirmer puis expédier', 'Prévenir le client que son colis arrive']) {
        await page.goto('/automatisations/nouvelle');
        await page.getByRole('button', { name: new RegExp(`^${name}`) }).tap();
        await tap('Activer');
        await see(`« ${name} » est activée.`);
    }

    await page.goto('/demonstration');
    await submit(named('Créer une fausse commande'));
    await until('Le client répond Oui', 15);
    await submit(named(/Le client répond Oui/));
    for (const [word, common] of [['PICKED_UP', 'Ramassé'], ['IN_TRANSIT', 'En route'], ['OUT_FOR_DELIVERY', 'En cours de livraison'], ['FAILED', 'Livraison échouée'], ['OUT_FOR_DELIVERY', 'En cours de livraison'], ['DELIVERED', 'Livré']]) {
        await until(`Passer à «\u00a0${word}`, 15);
        await submit(named(`Passer à «\u00a0${word}`));
        await until(`${word} → ${common}`, 15);
    }
    await until('DELIVERED → Livré', 15);
    assert.equal(await page.getByText(/→/).count(), 6, 'every news was received once');
    await shot('demo-a');
    await page.goto('/messages');
    assert.equal(await page.getByText('est en route').count(), 1, 'the customer is told once');
    console.log('ok company A sends its news');

    await connect('Livreur Démo B', { 'Clé Livreur Démo B': 'fausse-cle-b-1234', 'Numéro client': '4210' });
    await shot('livreur-b');
    await page.goto('/reglages/livreurs');
    await page.getByRole('radio', { name: /Livreur Démo B/ }).check();
    await tap('Enregistrer');
    await see('Votre livreur habituel est enregistré.');
    await page.getByLabel('Ville', { exact: true }).fill('Tanger');
    await page.getByLabel('Livreur', { exact: true }).selectOption({ label: 'Livreur Démo A' });
    await tap('Ajouter cette ville');
    await page.getByRole('button', { name: 'Retirer Tanger' }).waitFor();
    await shot('choix');

    await page.goto('/demonstration');
    await submit(named('Créer une fausse commande'));
    await until('Le client répond Oui', 15);
    await submit(named(/Le client répond Oui/));
    await page.goto('/');
    await until('Livreur Démo B ne reconnaît pas la ville', 15);
    await shot('accueil-ville');
    await page.getByRole('link', { name: 'Choisir la ville' }).tap();
    await page.getByLabel('Le nom chez Livreur Démo B').selectOption({ label: 'CASA' });
    await shot('villes');
    await page.getByRole('button', { name: /Enregistrer Casablanca/ }).tap();
    await see('Casablanca est reconnue.');
    await page.goto('/demonstration');
    await until('Passer à «\u00a0Ramassé', 15);
    await submit(named('Passer à «\u00a0Ramassé'));
    await see('MyFlow ne le sait pas encore.');
    await until('Ramassé → Ramassé', 130);
    await shot('demo-b');
    console.log('ok company B is asked by the scheduler, after its city was recognised');
    console.log('PASS');
} catch (error) {
    await page.screenshot({ path: new URL('./results/livraison-echec.png', import.meta.url).pathname.slice(1), fullPage: true }).catch(() => {});
    throw error;
} finally {
    await browser.close();
}
