// The admin's pages at three widths: log in, find a client, block them, and see that the client is out.
import { execFileSync } from 'node:child_process';
import assert from 'node:assert/strict';
import { chromium } from 'playwright-core';
import { check } from './check.mjs';

const base = process.env.BASE_URL ?? 'http://localhost:8080';
const mark = Date.now();
const admin = { email: `admin-${mark}@example.com`, password: `essai-${mark}-admin` };
execFileSync('docker', ['compose', 'exec', '-T', 'app', 'php', 'artisan', 'admin:create', '-n', admin.email], { cwd: new URL('../..', import.meta.url), input: `${admin.password}\n` });
const browser = await chromium.launch({ channel: 'chrome' });

async function open(width) {
    const context = await browser.newContext({ baseURL: base, viewport: { width, height: 812 }, deviceScaleFactor: 2, reducedMotion: 'reduce' });
    const page = await context.newPage();
    page.setDefaultTimeout(10_000);
    page.on('pageerror', (error) => { throw error; });
    return page;
}

try {
    await Promise.all([375, 768, 1280].map(async (width) => {
        const email = `client-${mark}-${width}@example.com`;
        const client = await open(width);
        await client.goto('/inscription');
        assert.equal(await client.locator('form input, form select').count(), 3, 'sign-up asks a name, an address and a password only');
        await client.getByLabel('Votre nom').fill(`Client Essai ${width}`);
        await client.getByLabel('Adresse e-mail').fill(email);
        await client.getByLabel('Mot de passe').fill('mot-de-passe-essai');
        await client.getByRole('button', { name: 'Créer mon compte' }).click();
        await client.waitForURL('**/configuration**');

        const page = await open(width);
        await page.goto('/administration');
        await page.waitForURL('**/administration/connexion');
        await check(page, 'connexion', width, 'admin');
        await page.getByLabel('Adresse e-mail').fill(admin.email);
        await page.getByLabel('Mot de passe').fill(admin.password);
        await page.getByRole('button', { name: 'Se connecter' }).click();
        await page.waitForURL((url) => url.pathname === '/administration');
        await page.getByRole('heading', { name: 'Clients', level: 1 }).waitFor();
        await check(page, 'clients', width, 'admin');

        await page.getByLabel(/Chercher/).fill(email);
        await page.getByText('1 client', { exact: true }).waitFor();
        await page.getByRole('button', { name: `Bloquer ${email}` }).click();
        await page.getByRole('button', { name: 'Oui, bloquer' }).click();
        await page.getByText('Bloqué', { exact: true }).waitFor();
        await check(page, 'bloque', width, 'admin');

        await client.goto('/configuration');
        await client.waitForURL('**/connexion');
        await client.getByText('Votre compte est bloqué').waitFor();
        await check(client, 'client-bloque', width, 'admin');
    }));
    console.log('ok admin');
} finally {
    await browser.close();
}
