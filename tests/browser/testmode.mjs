// The message editor and the test mode in Chrome: on a phone with fingers, and on a computer.
import assert from 'node:assert/strict';
import { chromium } from 'playwright-core';
import { check } from './check.mjs';

const base = process.env.BASE_URL ?? 'http://localhost:8080';
const browser = await chromium.launch({ channel: 'chrome' });

async function open(name, options) {
    const page = await (await browser.newContext({ baseURL: base, deviceScaleFactor: 2, reducedMotion: 'reduce', ...options })).newPage();
    page.setDefaultTimeout(15_000);
    page.on('pageerror', (error) => { throw error; });
    await page.goto('/inscription');
    await page.getByLabel('Votre nom').fill('Vendeur Essai');
    await page.getByLabel('Adresse e-mail').fill(`${name}-${Date.now()}@example.com`);
    await page.getByLabel('Mot de passe').fill('mot-de-passe-essai');
    await page.getByLabel('Mot de passe').press('Enter');
    await page.getByRole('link', { name: 'Commencer' }).click();
    await page.getByLabel('Nom de la boutique').fill('Boutique Essai');
    await page.getByLabel('Ville').fill('Rabat');
    await page.getByLabel('Téléphone').fill('06 00 00 00 00');
    await page.getByLabel('Téléphone').press('Enter');
    await page.getByText('Étape 2 sur 5').waitFor();
    return page;
}
async function fromCard(page, name) {
    await page.goto('/automatisations/nouvelle');
    await page.getByRole('button', { name }).click();
    await page.waitForURL(/automatisations\/\d+$/);
}
const count = (page) => page.locator('[data-count]').innerText().then(Number);

async function phone() {
    const width = 375;
    const page = await open('test-tel', { viewport: { width, height: 812 }, hasTouch: true, isMobile: true });
    const tap = (name) => page.getByRole('button', { name, exact: true }).tap();
    const panel = page.locator('#panel');
    const shot = (name) => check(page, name, width, 'test');

    await fromCard(page, /^Confirmer puis expédier/);
    await page.locator('[data-part^="step."]').first().tap();
    const text = panel.getByLabel('Question au client');
    const bubble = panel.locator('[data-preview]');
    await text.waitFor();
    assert.ok(!(await bubble.isVisible()), 'the preview waits behind its tab');

    // The counter follows each key, before the server answers
    await text.fill('Bonjour ');
    assert.equal(await count(page), 8);
    await panel.getByRole('button', { name: 'produit', exact: true }).tap();
    assert.equal(await text.inputValue(), 'Bonjour [produit]');
    assert.equal(await count(page), 17);
    await panel.getByLabel('Bouton pour être appelé (facultatif)').fill('Appelez-moi');
    await shot('message-texte');
    await panel.getByRole('tab', { name: 'Aperçu' }).tap();
    await panel.getByText('Bonjour Écouteurs sans fil').waitFor();
    assert.ok(!(await text.isVisible()), 'the text is behind its tab');
    assert.equal(await panel.locator('[data-preview-button]').count(), 4);
    await shot('message-apercu');
    // Arrow keys move between the tabs
    await page.keyboard.press('ArrowLeft');
    await text.waitFor();
    await page.waitForFunction(() => document.activeElement.id === 'tab-text');

    // A Darija text, then back to the seller's own
    await panel.getByText('Choisir un texte prêt').tap();
    await panel.locator('[data-starter=darija]').first().waitFor();
    await shot('message-textes-prets');
    await panel.locator('[data-starter=darija]').first().tap();
    await panel.getByText('Texte remplacé.').waitFor();
    assert.match(await text.inputValue(), /^السلام \[nom du client\]/);
    assert.equal(await text.evaluate((e) => getComputedStyle(e).direction), 'rtl');
    await panel.getByRole('tab', { name: 'Aperçu' }).tap();
    await panel.getByText('السلام Client Essai').waitFor();
    await shot('message-darija');
    await panel.getByRole('tab', { name: 'Texte', exact: true }).tap();
    await tap('Reprendre mon texte');
    await panel.getByText('Texte remplacé.').waitFor({ state: 'hidden' });
    assert.equal(await text.inputValue(), 'Bonjour [produit]');
    await text.fill('Bonjour [nom du client], confirmez-vous [produit] à [montant] ?');
    await panel.getByRole('button', { name: 'Terminé' }).tap();
    await panel.waitFor({ state: 'hidden' });
    console.log('ok phone: message editor');

    // The test, through the real worker
    await page.getByRole('link', { name: 'Tester' }).tap();
    await page.getByLabel('Nom du client').fill('Cliente Modifiée');
    await page.getByLabel('Montant en dirhams').fill('abc');
    await tap('Lancer le test');
    await page.getByText('Ce montant n’est pas lisible.').waitFor();
    await page.getByLabel('Montant en dirhams').fill('320,50');
    await shot('commande');
    await tap('Lancer le test');
    await page.getByText('Bonjour Cliente Modifiée, confirmez-vous Écouteurs sans fil à 320,50').waitFor();
    await tap('Appelez-moi');
    await page.getByText('Vous appelez le client.').waitFor();
    await shot('appel');
    await tap('Oui, je confirme');
    await page.getByText('Faux colis préparé').waitFor();
    await page.getByText('Le test est terminé.').waitFor();
    await shot('colis');
    await tap('Le livreur le ramasse');
    await page.locator('[data-status=shipped]').waitFor();
    await tap('Il part en livraison');
    await tap('Il est livré');
    await page.locator('[data-status=delivered]').waitFor();

    await tap('Recommencer');
    await tap('Non, j’annule');
    await page.getByText('Arrêté ici : la commande est annulée.').waitFor();
    await shot('annulee');
    // The fake orders stay out of the seller's own pages
    await page.goto('/suivi');
    await page.getByText('Aucune commande pour le moment').waitFor();
    console.log('ok phone: test mode');
}

async function computer() {
    const width = 1280;
    const page = await open('test-ordi', { viewport: { width, height: 900 } });
    const panel = page.locator('#panel');
    const click = (name) => page.getByRole('button', { name, exact: true }).click();
    const shot = (name) => check(page, name, width, 'test');

    await fromCard(page, /^Relancer un client/);
    await page.locator('[data-part^="step."]').first().click();
    const text = panel.getByLabel('Question au client');
    const [left, right] = [await text.boundingBox(), await panel.locator('[data-preview]').boundingBox()];
    assert.ok(right.x > left.x + left.width, 'the preview is beside the text');
    assert.ok(!(await panel.getByRole('tab').first().isVisible()), 'no tabs on a computer');
    await text.fill('a'.repeat(1001));
    await panel.getByText('Le texte est trop long.').waitFor();
    assert.equal(await count(page), 1001);
    await text.fill('Bonjour [nom du client], toujours intéressé ?');
    await panel.getByText('Bonjour Client Essai, toujours intéressé ?').waitFor();
    await shot('message');
    await panel.getByRole('button', { name: 'Terminé' }).click();
    // A condition that the fake order does not meet
    await click('+ Ajouter une condition');
    await panel.getByRole('button', { name: 'Montant de la commande' }).click();
    await panel.getByLabel('Montant en dirhams').fill('500');
    await page.locator('[data-summary]', { hasText: 'd’au moins 500 DH' }).waitFor();
    await panel.getByRole('button', { name: 'Terminé' }).click();

    await page.goto('/automatisations');
    await page.getByRole('link', { name: 'Tester Relancer un client qui ne répond pas' }).click();
    await click('Lancer le test');
    await page.getByText('L’automatisation attend ce moment.').waitFor();
    await click('Il ne répond pas');
    await page.getByText('Condition non remplie : cette commande est à 249,00 DH.').waitFor();
    await shot('condition');

    await click('Changer la fausse commande');
    await page.getByLabel('Montant en dirhams').fill('500');
    await page.getByLabel('Nom du client').fill('');
    await click('Lancer le test');
    await click('Il ne répond pas');
    await page.getByText('Bonjour cher client, toujours intéressé ?').waitFor();
    await page.getByText('Le client n’a pas encore répondu.').waitFor();
    await click('Il ne répond pas');
    await page.getByText('Attente sautée pour le test : 3 heures.').waitFor();
    await page.getByText('Vous liriez dans « À traiter »').waitFor();
    await page.getByText('Le test est terminé.').waitFor();
    await shot('relance');
    console.log('ok computer');
}

try {
    await Promise.all([phone, computer].map((run) => run().catch(async (error) => {
        await Promise.all(browser.contexts().flatMap((c) => c.pages()).map((p, i) => p.screenshot({ path: `results/test-echec-${i}.png` }).catch(() => {})));
        throw error;
    })));
    console.log('PASS');
} finally {
    await browser.close();
}
