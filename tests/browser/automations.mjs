// The automation screens in Chrome: on a phone with fingers, and on a computer with the keyboard only.
import assert from 'node:assert/strict';
import { chromium } from 'playwright-core';
import { check } from './check.mjs';

const base = process.env.BASE_URL ?? 'http://localhost:8080';
const browser = await chromium.launch({ channel: 'chrome' });

async function open(name, options) {
    const page = await (await browser.newContext({ baseURL: base, deviceScaleFactor: 2, reducedMotion: 'reduce', ...options })).newPage();
    page.setDefaultTimeout(10_000);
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
const summary = (page, text) => page.locator('[data-summary]', { hasText: text }).waitFor();
const card = (page, name) => page.locator(`[data-automation="${name}"]`);

async function phone() {
    const page = await open('auto-tel', { viewport: { width: 375, height: 812 }, hasTouch: true, isMobile: true });
    const tap = (name, options = {}) => page.getByRole('button', { name, exact: true, ...options }).tap();
    const panel = page.locator('#panel');
    const shot = (name) => check(page, name, 375, 'automatisation');

    // From a card
    await page.goto('/automatisations');
    await page.getByRole('link', { name: 'Créer ma première automatisation' }).tap();
    await page.waitForURL('**/nouvelle');
    await shot('nouvelle');
    await page.getByRole('button', { name: /^Remercier le client après la livraison/ }).tap();
    await summary(page, 'attendre 2 heures');
    await shot('depuis-carte');
    await tap('Activer');
    await page.getByText('« Remercier le client après la livraison » est activée.').waitFor();
    assert.equal(await page.getByRole('switch').getAttribute('aria-checked'), 'true');
    console.log('ok phone: from a card');

    // From zero, with its problems
    await page.getByRole('link', { name: 'Créer une automatisation' }).tap();
    await tap('Partir de zéro');
    await tap('Activer');
    await page.getByText('2 points à régler avant d’activer').waitFor();
    await shot('problemes');
    await page.getByRole('button', { name: /^Corriger : Choisissez quand/ }).tap();
    await panel.getByRole('radio', { name: 'Une commande arrive' }).check();
    await summary(page, 'Quand une commande arrive');
    await shot('fenetre-quand');
    await panel.getByRole('button', { name: 'Terminé' }).tap();
    await tap('+ Ajouter une condition');
    await panel.getByRole('button', { name: 'Montant de la commande' }).tap();
    await panel.getByLabel('Montant en dirhams').fill('500');
    await summary(page, 'seulement si le montant est d’au moins 500 DH');
    await panel.getByRole('button', { name: 'Terminé' }).tap();
    await tap('+ Ajouter une étape');
    await panel.getByRole('button', { name: /^Expédier la commande/ }).waitFor();
    await shot('fenetre-etapes');
    await panel.getByRole('button', { name: /^Expédier la commande/ }).tap();
    await panel.getByText('aucun n’est connecté').waitFor();
    await shot('fenetre-livreur-absent');
    await panel.getByRole('button', { name: 'Terminé' }).tap();
    await tap('+ Ajouter une étape');
    await panel.getByRole('button', { name: /^Demander au client/ }).tap();
    const text = panel.getByLabel('Question au client');
    await text.fill('Bonjour ');
    await panel.getByRole('button', { name: 'nom du client' }).tap();
    assert.equal(await text.inputValue(), 'Bonjour [nom du client]');
    await text.press('End');
    await text.pressSequentially(', confirmez-vous ?');
    await panel.getByRole('tab', { name: 'Aperçu' }).tap();
    await panel.locator('[data-preview]', { hasText: 'Bonjour Client Essai, confirmez-vous ?' }).waitFor();
    await panel.getByRole('tab', { name: 'Texte', exact: true }).tap();
    await shot('fenetre-question');
    // Closed right after typing: nothing is lost
    await panel.getByLabel('Bouton oui').fill('Oui merci');
    await panel.getByRole('button', { name: 'Terminé' }).tap();
    await panel.waitFor({ state: 'hidden' });
    await page.getByText('La commande n’est pas encore confirmée').first().waitFor();
    await tap('Monter l’étape 2');
    await summary(page, /attendre sa réponse, s’il dit oui, expédier la commande/);
    await page.getByText('Un point à régler avant d’activer').waitFor();
    await page.getByLabel('Nom', { exact: true }).fill('Grosses commandes');
    await page.getByText(/^Enregistré à/).waitFor();
    await page.waitForTimeout(1000);
    await shot('editeur');

    // Leave for the delivery company, then come back to the draft
    await page.getByRole('button', { name: /^Corriger : Aucun livreur/ }).tap();
    await panel.getByRole('link', { name: 'Connecter un livreur' }).tap();
    await page.getByRole('button', { name: /Livreur Démo A/ }).tap();
    await page.getByLabel('Clé Livreur Démo A').fill('fausse-cle-a-1234');
    await tap('Vérifier');
    await page.locator('[data-state=connected]').waitFor();
    await page.goto('/automatisations');
    await card(page, 'Grosses commandes').getByText('Brouillon').waitFor();
    await shot('liste');
    await page.getByRole('link', { name: 'Modifier Grosses commandes' }).tap();
    await summary(page, 'd’au moins 500 DH, demander au client');
    await page.locator('[data-part^="step."]').first().tap();
    assert.equal(await panel.getByLabel('Bouton oui').inputValue(), 'Oui merci');
    await panel.getByRole('button', { name: 'Terminé' }).tap();
    await page.getByRole('button', { name: /Expédier la commande/ }).tap();
    await panel.getByRole('radio', { name: 'Mon livreur habituel (Livreur Démo A)' }).waitFor();
    await panel.getByRole('radio', { name: 'Toujours Livreur Démo A' }).check();
    await summary(page, 'expédier la commande avec Livreur Démo A');
    await shot('fenetre-livreur');
    await panel.getByRole('button', { name: 'Terminé' }).tap();
    await tap('Activer');
    await page.getByText('« Grosses commandes » est activée.').waitFor();
    console.log('ok phone: from zero, left and opened again');

    // Edit an active one
    const thanks = 'Remercier le client après la livraison';
    await page.getByRole('link', { name: `Modifier ${thanks}` }).tap();
    await page.getByRole('button', { name: /Attendre 2 heures/ }).tap();
    await panel.getByLabel('Attendre').fill('5');
    await panel.getByRole('button', { name: 'Terminé' }).tap();
    await page.getByText('Vos changements ne sont pas encore appliqués').waitFor();
    await shot('modifier-active');
    await page.getByRole('link', { name: 'Retour aux automatisations' }).tap();
    await card(page, thanks).getByText('attendre 2 heures').waitFor();
    await page.getByRole('link', { name: `Modifier ${thanks}` }).tap();
    await summary(page, 'attendre 5 heures');
    await tap('Appliquer les changements');
    await card(page, thanks).getByText('attendre 5 heures').waitFor();
    assert.equal(await page.getByRole('switch', { name: thanks }).getAttribute('aria-checked'), 'true');
    console.log('ok phone: edit an active one');

    await tap(`Dupliquer ${thanks}`);
    await tap(`Supprimer Copie de ${thanks}`);
    await page.getByRole('dialog', { name: /^Supprimer/ }).waitFor();
    await tap('Oui, la supprimer');
    await page.getByText(`« Copie de ${thanks} » est supprimée.`).waitFor();
    assert.equal(await page.locator('[data-automation]').count(), 2);
    await page.getByRole('switch', { name: thanks }).tap();
    await page.getByText(/est arrêtée/).waitFor();
    console.log('ok phone: duplicate, delete, turn off');
}

async function keyboard() {
    const page = await open('auto-clavier', { viewport: { width: 1280, height: 800 } });
    const focused = () => page.evaluate(() => {
        const e = document.activeElement;
        return e === document.body ? '' : (e.getAttribute('aria-label') ?? (e.labels?.[0] ?? e).textContent).trim().replace(/\s+/g, ' ');
    });
    /** Tab until it is reached, always with a visible focus. */
    async function reach(name, key = 'Tab') {
        const seen = [];
        for (let i = 0; i < 60; i++) {
            await page.keyboard.press(key);
            const now = await focused();
            if (now.match(name)) {
                assert.notEqual(await page.evaluate(() => getComputedStyle(document.activeElement.type === 'radio' ? document.activeElement.closest('label') : document.activeElement).outlineStyle), 'none', `no visible focus on ${now}`);
                return;
            }
            seen.push(now.slice(0, 30));
        }
        throw new Error(`the keyboard never reaches ${name}: ${seen.join(' | ')}`);
    }
    const press = async (name) => { await reach(name); await page.keyboard.press('Enter'); };
    async function lands(name) {
        for (const end = Date.now() + 5000; Date.now() < end; await page.waitForTimeout(50)) if ((await focused()).match(name)) return;
        throw new Error(`the focus is on "${await focused()}" instead of ${name}`);
    }

    await page.goto('/automatisations');
    await press(/^Créer ma première/);
    await page.waitForURL('**/nouvelle');
    await press(/^Partir de zéro/);
    await page.waitForURL(/automatisations\/\d+$/);
    await page.locator('#panel').waitFor({ state: 'attached' });
    await press(/^Quand/);
    await lands(/^Quand commencer/);
    await reach(/^Une commande arrive/);
    await page.keyboard.press('Space');
    for (let i = 0; i < 6; i++) await page.keyboard.press('ArrowDown');
    await summary(page, 'Quand le colis est livré');
    await page.keyboard.press('Escape');
    await lands(/^Quand/);

    await press(/^\+ Ajouter une étape/);
    await lands(/^Que faire ensuite/);
    await press(/^Attendre/);
    await lands(/^Attendre$/);
    await summary(page, 'attendre 2 heures');
    await press(/^Terminé/);
    await lands(/^Alors\s*Attendre 2 heures/);
    await press(/^\+ Ajouter une étape/);
    await lands(/^Que faire ensuite/);
    await press(/^Envoyer un message/);
    await lands(/^Envoyer un message$/);
    await reach(/^Message au client/);
    await page.keyboard.press('Control+A');
    await page.keyboard.type('Merci ');
    await press(/^nom du client/);
    await lands(/^Message au client/);
    await page.keyboard.type(' !');
    await summary(page, 'Merci [nom du client] !');
    await page.keyboard.press('Escape');
    await lands(/^Puis\s*Envoyer/);

    // Up and down, and the focus follows the step
    await press(/^Monter l’étape 2/);
    await summary(page, /livré, envoyer/);
    await lands(/^Descendre l’étape 1/);
    await page.keyboard.press('Enter');
    await summary(page, /livré, attendre/);
    await lands(/^Monter l’étape 2/);
    await check(page, 'clavier', 1280, 'automatisation');

    await press(/^Activer/);
    await page.waitForURL('**/automatisations');
    await reach(/^Mon automatisation/);
    await page.keyboard.press('Space');
    await page.getByText('« Mon automatisation » est arrêtée.').waitFor();
    await press(/^Supprimer Mon automatisation/);
    await lands(/^La garder/);
    await page.keyboard.press('Escape');
    await lands(/^Supprimer Mon automatisation/);
    await page.keyboard.press('Enter');
    await press(/^Oui, la supprimer/);
    await page.getByText('Aucune automatisation').waitFor();
    console.log('ok keyboard only');

    // Drag and drop, with a mouse
    await page.goto('/automatisations/nouvelle');
    await page.getByRole('button', { name: /^Relancer un client/ }).click();
    await summary(page, ', puis attendre 3 heures');
    const steps = page.locator('[data-step]');
    await steps.nth(3).scrollIntoViewIfNeeded();
    await page.evaluate(() => document.querySelector('[data-step]').scrollIntoView());
    const [from, to] = [await steps.nth(3).locator('[wire\\:sort\\:handle]').boundingBox(), await steps.nth(1).boundingBox()];
    await page.mouse.move(from.x + 10, from.y + 20);
    await page.mouse.down();
    await page.mouse.move(to.x + 20, to.y + 30, { steps: 12 });
    await page.mouse.move(to.x + 20, to.y + 5, { steps: 5 });
    await page.mouse.up();
    await page.getByText(/^Étape déplacée/).waitFor({ state: 'attached' });
    // The screen and the saved draft agree
    const order = async () => (await steps.allInnerTexts()).map((text) => text.split('\n')[1]);
    const shown = await order();
    assert.ok(shown.findIndex((text) => text.startsWith('Vous alerter')) < 3, shown.join(' | '));
    await page.reload();
    assert.deepEqual(await order(), shown);
    await check(page, 'editeur', 1280, 'automatisation');
    console.log('ok drag and drop');
}

try {
    await Promise.all([phone, keyboard].map((run) => run().catch(async (error) => {
        await Promise.all(browser.contexts().flatMap((c) => c.pages()).map((p, i) => p.screenshot({ path: `results/automatisation-echec-${i}.png` }).catch(() => {})));
        throw error;
    })));
    console.log('PASS');
} finally {
    await browser.close();
}
