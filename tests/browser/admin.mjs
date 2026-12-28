// The admin's pages at three widths: log in, open a client, sort out the errors, block the client, and see that they are out.
// The failures are made on purpose in this copy, with the simulated messages: nothing is ever really sent.
import { execFile, execFileSync } from 'node:child_process';
import { promisify } from 'node:util';
import assert from 'node:assert/strict';
import { chromium } from 'playwright-core';
import { check } from './check.mjs';

const base = process.env.BASE_URL ?? 'http://localhost:8080';
const mark = Date.now();
const admin = { email: `admin-${mark}@example.com`, password: `essai-${mark}-admin` };
const artisan = (args, input) => execFileSync('docker', ['compose', 'exec', '-T', 'app', 'php', 'artisan', ...args], { cwd: new URL('../..', import.meta.url), input }).toString();
artisan(['admin:create', '-n', admin.email], `${admin.password}\n`);
// Never blocks: the other widths run at the same time, and their timers would run out.
const php = async (code) => (await promisify(execFile)('docker', ['compose', 'exec', '-T', 'app', 'php', 'artisan', 'tinker', '--execute', code], { cwd: new URL('../..', import.meta.url) })).stdout.trim();

/** A shop with a long name, one message that did not leave, 24 other errors and a few orders. Answers the number of the failed one. */
const fill = (email, width) => php(`
    // Also at night, when a message would wait for the morning instead of failing.
    config(['queue.default' => 'sync', 'myflow.quiet_hours' => [24, 0]]);
    $seller = App\\Models\\Seller::where('email', '${email}')->sole();
    $seller->forceFill(['shop_name' => 'Boutique Essai des Artisans de Casablanca ${width}', 'shop_city' => 'Casablanca'])->save();
    app()->instance(App\\Messaging\\SimulatedMessenger::class, new class extends App\\Messaging\\SimulatedMessenger {
        public function send(App\\Models\\Order $order, string $text, ?array $buttons, string $key, string $source = ''): ?string { throw new App\\Exceptions\\NotDelivered; }
    });
    Database\\Seeders\\FakeOrders::create($seller, 22);
    app(App\\Support\\Tenant::class)->run($seller->id, function () use ($seller) {
        $store = App\\Models\\Connection::create(['kind' => 'store', 'company' => 'custom_site', 'name' => 'Site des artisans', 'credentials' => ['key' => 'cle-essai'], 'verified_at' => now()]);
        App\\Automations\\Templates::activate(App\\Automations\\Templates::for('confirm_only'));
        try {
            app(App\\Services\\OrderFlow::class)->receive(new App\\Stores\\IncomingOrder(number: 'ESSAI-1', customerName: 'Cliente Essai', customerPhone: '+212600000000', city: 'Rabat', address: '1 rue de l Exemple', total: '199.00', items: [['name' => 'Montre', 'quantity' => 1, 'unit_price' => '199.00']], isTest: false), $store->id);
        } catch (App\\Exceptions\\NotDelivered) {}
        $failed = App\\Models\\Incident::sole()->id;
        $kinds = [['order', 'bad_order'], ['connection', 'bad_key'], ['delivery_status', 'status_silent'], ['parcel', 'refused']];
        for ($i = 1; $i <= 24; $i++) {
            [$type, $reason] = $kinds[$i % 4];
            DB::table('incidents')->insert(['seller_id' => $seller->id, 'connection_id' => $store->id, 'type' => $type, 'reason' => $reason, 'key' => "essai:$i", 'attempts' => $i, 'happened_at' => now()->subHours($i), 'last_at' => now()->subHours($i)]);
        }
        echo $failed;
    });`);
const count = async (table, where, email) => Number(await php(`echo DB::table('${table}')->where(${where})->where('seller_id', App\\Models\\Seller::where('email', '${email}')->sole()->id)->count();`));
const browser = await chromium.launch({ channel: 'chrome' });

async function open(width) {
    const context = await browser.newContext({ baseURL: base, viewport: { width, height: 812 }, deviceScaleFactor: 2, reducedMotion: 'reduce' });
    const page = await context.newPage();
    page.setDefaultTimeout(10_000);
    page.on('pageerror', (error) => { throw error; });
    return page;
}

try {
    const all = await Promise.all([375, 768, 1280].map(async (width) => {
        const email = `client-${mark}-${width}@example.com`;
        const client = await open(width);
        await client.goto('/inscription');
        assert.equal(await client.locator('form input, form select').count(), 3, 'sign-up asks a name, an address and a password only');
        await client.getByLabel('Votre nom').fill(`Client Essai ${width}`);
        await client.getByLabel('Adresse e-mail').fill(email);
        await client.getByLabel('Mot de passe').fill('mot-de-passe-essai');
        await client.getByRole('button', { name: 'Créer mon compte' }).click();
        await client.getByRole('heading', { name: 'Ce que vous pouvez faire' }).waitFor();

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

        // A client without anything yet
        await page.getByLabel(/Chercher/).fill(email);
        await page.getByText('1 client', { exact: true }).waitFor();
        await page.getByRole('link', { name: /Boutique sans nom/ }).click();
        await page.waitForURL(/\/administration\/clients\/\d+$/);
        await page.getByText('Aucune commande pour le moment.').waitFor();
        await page.getByText('Aucune erreur. Tout fonctionne.').waitFor();
        await check(page, 'client-vide', width, 'admin');
        const detail = new URL(page.url()).pathname;

        await page.goto('/administration/erreurs');
        if (await page.getByText('Aucune erreur. Tout fonctionne.').isVisible()) {
            await check(page, 'erreurs-vide', width, 'admin');
        }

        return { width, email, client, page, detail };
    }));

    const failed = await Promise.all(all.map(({ email, width }) => fill(email, width)));

    await Promise.all(all.map(async ({ width, email, client, page, detail }, i) => {
        const id = detail.split('/').pop();
        await page.goto(detail);
        await page.getByRole('heading', { name: /Boutique Essai des Artisans/, level: 1 }).waitFor();
        assert.equal(await page.locator('[data-orders] > li').count(), 20, 'the twenty most recent orders');
        const text = await page.locator('main').innerText();
        for (const secret of ['+212', 'cle-essai', 'rue de l Exemple']) {
            assert.ok(!text.includes(secret), `${secret} must stay out of the page`);
        }
        await check(page, 'client', width, 'admin');

        // Filters and pages together
        await page.goto('/administration/erreurs');
        await page.getByLabel('Boutique', { exact: true }).selectOption(id);
        await page.getByText('25 erreurs', { exact: true }).waitFor();
        assert.equal(await page.locator('[data-error]').count(), 20);
        await check(page, 'erreurs', width, 'admin');
        await page.getByRole('button', { name: 'Suivant' }).click();
        await page.waitForFunction(() => document.querySelectorAll('[data-error]').length === 5);
        assert.ok(new URL(page.url()).searchParams.get('boutique') === id, 'the filter stays on page 2');
        await check(page, 'erreurs-page-2', width, 'admin');
        await page.getByLabel('Type', { exact: true }).selectOption({ label: 'Connexion perdue' });
        await page.getByText('6 erreurs', { exact: true }).waitFor();
        await page.getByLabel('État', { exact: true }).selectOption({ label: 'Résolues' });
        await page.getByText('Aucune erreur trouvée').waitFor();
        await check(page, 'erreurs-aucune', width, 'admin');

        // Pressed twice quickly, on the only one that can be sent again
        await page.goto(`/administration/erreurs?boutique=${id}&type=message`);
        const line = page.locator(`[data-error="${failed[i]}"]`);
        await line.getByRole('button', { name: /Réessayer/ }).dblclick();
        await page.locator('#news').getByText(/Le nouvel essai est lancé|Un essai est déjà en cours|déjà résolue/).waitFor();
        await check(page, 'erreurs-essai', width, 'admin');
        const hour = Number(await php("echo now(config('myflow.timezone'))->hour;"));
        if (hour >= 9 && hour < 21) {
            await page.waitForFunction((one) => !document.querySelector(`[data-error="${one}"]`), failed[i], { timeout: 30_000 });
            assert.equal(await count('messages', "['status' => 'sent']", email), 1, 'one message left');
        } else {
            console.log('not checked: at night, messages wait for the morning');
        }
        assert.equal(await count('admin_actions', "['action' => 'retry']", email), 1, 'one try, although pressed twice');

        // Resolved by hand
        await page.goto(`/administration/erreurs?boutique=${id}&type=order`);
        const order = page.locator('[data-error]').first();
        const solved = await order.getAttribute('data-error');
        await order.getByRole('button', { name: /Marquer comme résolu/ }).click();
        await page.getByRole('dialog').getByRole('button', { name: 'Oui, elle est résolue' }).click();
        await page.locator(`[data-error="${solved}"]`).waitFor({ state: 'detached' });

        // The client refused, by the address and by a request copied from the admin's page
        const html = await (await page.request.get('/administration/erreurs')).text();
        const snapshot = html.match(/wire:snapshot="([^"]+)"/)[1].replaceAll('&quot;', '"').replaceAll('&#039;', "'").replaceAll('&amp;', '&');
        const send = async (from, address, method, params, token) => {
            await from.goto(address);
            const { uri, csrf } = await from.evaluate(() => {
                const script = document.querySelector('script[data-update-uri]');
                return { uri: script.dataset.updateUri, csrf: script.dataset.csrf };
            });
            const answer = await from.request.post(uri, { headers: { 'X-Livewire': '1', 'X-CSRF-TOKEN': token ?? csrf }, data: { _token: token ?? csrf, components: [{ snapshot, updates: {}, calls: [{ method, params, metadata: {} }] }] } });
            return answer.status();
        };
        const next = Number(await page.locator('[data-error]').first().getAttribute('data-error'));
        assert.equal(await send(page, '/administration/erreurs', 'clear', []), 200, 'the copied request is a good one');
        assert.equal(await send(page, '/administration/erreurs', 'resolve', [next], 'faux'), 419, 'refused without the page\'s own code');
        assert.equal(await send(client, '/suivi', 'resolve', [next]), 403, 'refused to a client');
        assert.equal(await send(client, '/suivi', 'retry', [next]), 403, 'refused to a client');
        for (const address of ['/administration', '/administration/erreurs', detail]) {
            assert.equal((await client.goto(address)).status(), 403, `${address} is refused to a client`);
        }
        await check(client, 'refuse', width, 'admin');

        await page.goto(detail);
        await page.getByRole('button', { name: 'Bloquer', exact: true }).click();
        await page.getByRole('button', { name: 'Oui, bloquer' }).click();
        await page.getByText('Accès bloqué', { exact: true }).waitFor();
        await page.goto('/administration');
        await page.getByLabel(/Chercher/).fill(email);
        await page.getByText('1 client', { exact: true }).waitFor();
        await page.getByText('Accès bloqué', { exact: true }).waitFor();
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
