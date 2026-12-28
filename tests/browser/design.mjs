// Checks the components and the menu pages in Chrome at three widths, and with the keyboard only.
import { fileURLToPath } from 'node:url';
import assert from 'node:assert/strict';
import { chromium } from 'playwright-core';
import { check, results } from './check.mjs';

const base = process.env.BASE_URL ?? 'http://localhost:8080';
const browser = await chromium.launch({ channel: 'chrome' });

async function menu(page, width) {
    const box = await page.getByRole('navigation', { name: 'Menu principal' }).boundingBox();
    if (width < 768) assert.ok(box.y > 600 && box.width === width, 'the menu is at the bottom');
    else assert.ok(box.x === 0 && box.y === 0 && box.width < 300, 'the menu is on the side');
}

async function keyboard(page, width) {
    await page.keyboard.press('Tab');
    assert.equal(await page.evaluate(() => document.activeElement.getAttribute('href')), '#content', 'the first stop skips the menu');
    const seen = [];
    for (let i = 0; i < 60; i++) {
        await page.keyboard.press('Tab');
        const now = await page.evaluate(() => {
            const e = document.activeElement;
            const target = ['radio', 'checkbox'].includes(e.type) ? e.closest('label') : e;
            return { text: (e.textContent.trim() || e.id || e.tagName).slice(0, 40), outline: getComputedStyle(target).outlineStyle, body: e === document.body };
        });
        if (now.body) break;
        assert.notEqual(now.outline, 'none', `no visible focus on ${now.text}`);
        seen.push(now.text);
    }
    for (const text of ['Accueil', width < 768 ? 'Plus' : 'Paramètres', 'Enregistrer', 'g-phone', 'Annuler la commande']) {
        assert.ok(seen.some((s) => s.includes(text)), `the keyboard never reaches ${text}`);
    }
    const opener = page.getByRole('button', { name: 'Annuler la commande' });
    await opener.focus();
    await page.keyboard.press('Enter');
    const dialog = page.getByRole('dialog', { name: /Annuler cette commande/ });
    await dialog.waitFor();
    const focused = () => page.evaluate(() => document.activeElement.textContent.trim());
    assert.equal(await focused(), 'Garder la commande', 'the window starts on the safe choice');
    await page.keyboard.press('Tab');
    assert.equal(await focused(), 'Oui, l’annuler');
    await page.keyboard.press('Escape');
    await dialog.waitFor({ state: 'hidden' });
    assert.equal(await focused(), 'Annuler la commande', 'the focus returns to the button');
    console.log(`ok keyboard, ${seen.length} stops`);
}

try {
    await Promise.all([375, 768, 1440].map(async (width) => {
        const height = { 375: 812, 768: 1024, 1440: 900 }[width];
        const context = await browser.newContext({ baseURL: base, viewport: { width, height }, deviceScaleFactor: 2, reducedMotion: 'reduce' });
        const page = await context.newPage();
        page.setDefaultTimeout(10_000);
        page.on('pageerror', (error) => { throw error; });
        await page.goto('/composants');
        await menu(page, width);
        await check(page, 'composants', width);
        if (width !== 768) await keyboard(page, width);
        await page.getByRole('button', { name: 'Annuler la commande' }).click();
        await page.screenshot({ path: fileURLToPath(new URL(`design-fenetre-${width}.png`, results)) });

        // The real pages, still empty
        await page.goto('/inscription');
        await check(page, 'inscription', width);
        await page.getByLabel('Votre nom').fill('Vendeur Essai');
        await page.getByLabel('Adresse e-mail').fill(`design-${width}-${Date.now()}@example.com`);
        await page.getByLabel('Mot de passe').fill('mot-de-passe-essai');
        await page.getByRole('button', { name: 'Créer mon compte' }).click();
        await page.getByRole('heading', { name: 'Ce que vous pouvez faire' }).waitFor();
        for (const [name, address] of [['accueil', '/'], ['suivi', '/suivi'], ['commande-nouvelle', '/suivi/nouvelle'], ['boutiques', '/reglages/boutiques/ajouter'], ['whatsapp', '/reglages/whatsapp'], ['automatisations', '/automatisations'], ['nouvelle', '/automatisations/nouvelle'], ['messages', '/messages'], ['resultats', '/resultats'], ['connexions', '/reglages/connexions'], ['parametres', '/reglages'], ['livreurs', '/reglages/livreurs'], ['connecter', '/reglages/livreurs/connecter'], ['livreur-b', '/reglages/livreurs/connecter?livreur=demo_b'], ['livreur-sendit', '/reglages/livreurs/connecter?livreur=sendit'], ['villes', '/reglages/villes'], ['demonstration', '/demonstration'], ['introuvable', '/nulle-part']]) {
            await page.goto(address);
            if (name !== 'introuvable') await menu(page, width);
            await check(page, name, width);
        }

        if (width === 375) {
            // The pages that do not fit in the bottom bar
            await page.goto('/');
            await page.getByRole('button', { name: 'Plus', exact: true }).click();
            await page.getByRole('dialog', { name: 'Plus' }).waitFor();
            await page.screenshot({ path: fileURLToPath(new URL('design-plus-375.png', results)) });
            await page.getByRole('dialog', { name: 'Plus' }).getByRole('link', { name: 'Automatisations' }).click();
            await page.waitForURL('**/automatisations');

            // Our French window replaces Livewire's own messages
            await page.goto('/configuration/1');
            await context.setOffline(true);
            await page.getByRole('button', { name: 'Continuer', exact: true }).click();
            await page.getByText('Votre téléphone n’arrive pas à nous joindre.').waitFor();
            await context.setOffline(false);
            await page.getByRole('button', { name: 'Fermer' }).click();
            for (const [status, text] of [[419, 'la page n’est plus à jour'], [500, 'Nous avons un problème de notre côté.']]) {
                await page.route('**/livewire*/update', (route) => route.fulfill({ status, body: 'Technical English page' }));
                await page.getByRole('button', { name: 'Continuer', exact: true }).click();
                await page.getByText(text).waitFor();
                assert.equal(await page.getByText('Technical English page').count(), 0);
                await page.unroute('**/livewire*/update');
                if (status === 419) await page.getByRole('button', { name: 'Fermer' }).click();
            }
            await page.screenshot({ path: fileURLToPath(new URL('design-probleme-375.png', results)) });
            // A real lost session opens the login page
            await page.getByRole('button', { name: 'Fermer' }).click();
            await context.clearCookies();
            await page.getByRole('button', { name: 'Continuer', exact: true }).click();
            await page.waitForURL('**/connexion');
            console.log('ok offline, expired page, server error and lost session');
        }
    }));
    console.log('PASS');
} finally {
    await browser.close();
}
