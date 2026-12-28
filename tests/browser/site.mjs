// The public website in Chrome at four widths: menus, answers, tabs, questions, keyboard and accessibility.
import assert from 'node:assert/strict';
import { chromium } from 'playwright-core';
import { check } from './check.mjs';

const base = process.env.BASE_URL ?? 'http://localhost:8080';
const browser = await chromium.launch({ channel: 'chrome' });

try {
    await Promise.all([360, 768, 1024, 1440].map(async (width) => {
        const context = await browser.newContext({ baseURL: base, viewport: { width, height: width < 768 ? 780 : 900 }, reducedMotion: 'reduce' });
        const page = await context.newPage();
        page.setDefaultTimeout(30_000); // the home page is very tall to draw
        page.on('pageerror', (error) => { throw error; });
        await page.goto('/');
        await page.evaluate(() => document.querySelectorAll('img[loading=lazy]').forEach((image) => { image.loading = 'eager'; }));
        await page.waitForLoadState('networkidle');
        // Loaded or failed, but no longer on its way: only a missing picture is an error.
        await page.waitForFunction(() => [...document.images].every((i) => i.complete));
        assert.deepEqual(await page.evaluate(() => [...document.images].filter((i) => i.checkVisibility() && !i.naturalWidth).map((i) => i.src)), [], 'every picture is there');
        await check(page, 'accueil', width, 'site');

        // From the first screen: sign up, log in, see the prices, or read on
        const first = page.locator('main section').first();
        for (const [name, address] of [['Créer mon compte', '/inscription'], ['Voir les tarifs', '/tarifs'], ['Se connecter', '/connexion'], ['Découvrir MyFlow', '/']]) {
            const link = first.getByRole('link', { name });
            assert.equal(new URL(await link.evaluate((e) => e.href)).pathname, address);
        }
        assert.equal(await page.locator('[data-pack]').count(), 3);

        if (width < 1024) {
            await page.getByRole('button', { name: 'Ouvrir le menu' }).click();
            const menu = page.getByRole('dialog', { name: 'Menu' });
            await menu.getByText('Commandes', { exact: true }).click();
            await check(page, 'menu', width, 'site');
            await menu.getByRole('link', { name: /^Livraison/ }).click();
            await menu.waitFor({ state: 'hidden' });
            assert.equal(new URL(page.url()).hash, '#livraison');
        } else {
            const product = page.getByRole('button', { name: 'Produit', exact: true });
            await product.focus();
            await page.keyboard.press('Enter');
            await page.locator('#menu-product').waitFor();
            const box = await page.locator('#menu-product').boundingBox();
            assert.ok(box.x >= 0 && box.x + box.width <= width, 'the menu fits on the screen');
            await check(page, 'menu', width, 'site');
            await page.keyboard.press('Escape');
            assert.ok(await page.locator('#menu-product').isHidden());
            assert.equal(await page.evaluate(() => document.activeElement.textContent.trim()), 'Produit', 'the focus returns to the button');
        }

        // Each answer shows what MyFlow does
        const chat = page.locator('[data-chat]').first();
        await chat.getByRole('button', { name: 'Changer de produit' }).click();
        await chat.getByText('Commande placée dans « À appeler »').waitFor();
        await chat.getByRole('button', { name: 'Recommencer' }).click();
        await chat.getByRole('button', { name: 'Oui, je confirme' }).waitFor();

        await page.getByRole('tab', { name: /Choisir/ }).focus();
        await page.keyboard.press('ArrowRight');
        await page.getByRole('heading', { name: 'Testez avec une fausse commande' }).waitFor();
        await page.keyboard.press('End');
        await page.getByRole('heading', { name: 'Regardez ce qui marche' }).waitFor();
        await page.getByRole('tab', { name: /Mehdi Modèle/ }).click();
        await page.getByText('Le colis est revenu chez vous').waitFor();

        await page.getByRole('button', { name: 'Agrandir l’image' }).click();
        await page.locator('#board').waitFor();
        await page.keyboard.press('Escape');

        // A link to a question opens it, and closes the others
        await page.getByRole('link', { name: 'Comment envoyer mon fichier' }).click();
        await page.getByText('Enregistrez-le au format CSV').waitFor();
        assert.equal(await page.locator('details[name=faq][open]').count(), 1);
        await page.getByText('Comparer les livreurs').click();
        await check(page, 'ouvert', width, 'site');

        // The packs, and only what differs between them
        await page.goto('/tarifs');
        assert.equal(await page.locator('[data-pack]').count(), 3);
        await check(page, 'tarifs', width, 'site');
        assert.ok(await page.locator('[data-compare]').evaluate((e) => e.offsetWidth <= e.parentElement.clientWidth), 'the three packs are visible without scrolling');
        await page.getByRole('button', { name: 'Les différences' }).click();
        assert.equal(await page.locator('[data-same]:visible').count(), 0);
        assert.ok(await page.getByRole('row', { name: /Plusieurs boutiques/ }).isVisible());
        await page.getByRole('button', { name: 'Toutes les options' }).click();
        assert.ok(await page.getByRole('row', { name: /Mode test/ }).isVisible());
        await page.locator('footer').getByRole('link', { name: 'Mode test' }).click();
        await page.waitForURL('**/#essai');
    }));

    // With movement: what is below the screen appears when it is reached
    const page = await browser.newPage({ baseURL: base, viewport: { width: 1440, height: 900 } });
    await page.goto('/');
    const last = page.locator('.rise').last();
    assert.equal(await last.evaluate((e) => getComputedStyle(e).opacity), '0');
    await last.scrollIntoViewIfNeeded();
    await page.waitForFunction((e) => getComputedStyle(e).opacity === '1', await last.elementHandle());

    // Without JavaScript nothing is hidden
    const plain = await (await browser.newContext({ baseURL: base, javaScriptEnabled: false })).newPage();
    await plain.goto('/');
    assert.equal(await plain.locator('.rise').count(), 0);
    await plain.getByRole('link', { name: 'Créer mon compte' }).first().click();
    await plain.waitForURL('**/inscription');
    console.log('PASS');
} finally {
    await browser.close();
}
