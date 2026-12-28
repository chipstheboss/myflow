// Every way to bring orders, in Chrome on a phone and on a computer: the false shop, a file, an order written by hand,
// then a correction, and an automation for only one store. Everything goes through the real worker.
import assert from 'node:assert/strict';
import { chromium } from 'playwright-core';
import { check } from './check.mjs';

const base = process.env.BASE_URL ?? 'http://localhost:8080';
const browser = await chromium.launch({ channel: 'chrome' });

const file = [
    'Numéro;Nom;Téléphone;Ville;Adresse;Produit;Quantité;Total',
    'F-1;Cliente Essai;0600000000;fes;1 rue de l’Exemple;Montre;1;199,00',
    'F-2;Client Essai;0600000001;Ville Inventée;2 rue de l’Exemple;Sac à main;2;1 249,50 DH',
    'F-3;Client Essai;12;Rabat;3 rue de l’Exemple;Montre;1;199,00',
].join('\r\n');

// As Excel saves it: its curved apostrophe is not in latin1.
const windows = (text) => Buffer.from(text.replaceAll('’', '\x92'), 'latin1');

async function scenario(width, options) {
    const page = await (await browser.newContext({ baseURL: base, deviceScaleFactor: 2, reducedMotion: 'reduce', viewport: { width, height: 812 }, ...options })).newPage();
    page.setDefaultTimeout(15_000);
    page.on('pageerror', (error) => { throw error; });
    const press = (name) => page.getByRole('button', { name }).first().click();
    const go = (name) => page.getByRole('link', { name, exact: true }).first().click();
    const see = (text) => page.getByText(text).first().waitFor();
    const shot = (name) => check(page, name, width, 'boutiques');

    await page.goto('/inscription');
    await page.getByLabel('Votre nom').fill('Vendeur Essai');
    await page.getByLabel('Adresse e-mail').fill(`boutiques-${width}-${Date.now()}@example.com`);
    await page.getByLabel('Mot de passe').fill('mot-de-passe-essai');
    await page.getByLabel('Mot de passe').press('Enter');
    await page.getByRole('link', { name: 'Commencer' }).click();
    await page.getByLabel('Nom de la boutique').fill('Boutique Essai');
    await page.getByLabel('Ville').fill('Rabat');
    await page.getByLabel('Téléphone').fill('06 00 00 00 00');
    await page.getByLabel('Téléphone').press('Enter');

    // The false shop, from the setup
    await see('D’où viennent vos commandes ?');
    await shot('choix');
    await press('J’utilise une autre plateforme');
    await page.getByLabel('Nom de la plateforme').fill('Plateforme Essai');
    await press('Envoyer ma demande');
    await see('Votre demande pour Plateforme Essai est enregistrée.');
    await press(/Boutique Démo/);
    await see('Appuyez sur le bouton : une fausse commande arrivera ici.');
    await shot('demo');
    await press('Passer une fausse commande');
    await see('Étape 3 sur 5');
    await see('Boutique Démo est connectée.');
    await shot('demo-connectee');
    await page.goto('/suivi');
    await page.locator(width < 1280 ? '[data-cards] article' : '[data-table] tr', { hasText: 'ESSAI-' }).first().waitFor();
    console.log(`ok ${width}: the false shop`);

    // The website's own key: paste, save, then the address to give to the site
    await page.goto('/reglages/connexions');
    await page.getByLabel('Clé de votre site').fill('trop-courte');
    await page.getByRole('button', { name: 'Enregistrer', exact: true }).first().click();
    await see('Cette clé est trop courte');
    await shot('cle-erreur');
    await page.getByLabel('Clé de votre site').fill('fausse-cle-du-site-pour-essai-1234');
    await page.getByRole('button', { name: 'Enregistrer', exact: true }).first().click();
    await see('La clé de votre site est enregistrée.');
    await see('••••1234');
    assert.match(await page.getByLabel('Adresse à copier', { exact: true }).inputValue(), /\/boutique\/[^/]+\/commandes$/);
    await shot('cle-enregistree');
    await page.locator('[data-connect=site]').getByRole('link', { name: /^Gérer (?!Boutique Démo)/ }).click();
    await press('Déconnecter');
    await press('Oui, déconnecter');
    await see('est déconnectée.');

    // Its page: a name and the orders already placed
    await page.goto('/reglages/connexions');
    await go('Gérer Boutique Démo');
    await page.getByLabel('Nom de la boutique dans MyFlow').fill('Ma fausse boutique');
    await page.getByRole('button', { name: 'Enregistrer', exact: true }).last().click();
    await see('Le nom est enregistré.');
    await press('Passer une fausse commande');
    await see('Une fausse commande arrive.');
    await press('Les ajouter sans rien envoyer');
    await see('Vos commandes arrivent.');
    await shot('gerer');

    // A file
    await page.goto('/reglages/boutiques/ajouter');
    await press(/Excel/);
    await page.getByRole('link', { name: 'Envoyer un fichier' }).waitFor();
    await shot('fichier-explication');
    await go('Envoyer un fichier');
    await page.getByLabel('Votre fichier').setInputFiles({ name: 'photo.png', mimeType: 'image/png', buffer: Buffer.from('x') });
    await see('Ce n’est pas un fichier CSV.');
    await page.getByLabel('Votre fichier').setInputFiles({ name: 'commandes.csv', mimeType: 'text/csv', buffer: windows(file) });
    await see('2 commandes trouvées');
    await see('1 rue de l’Exemple');
    await see('Ligne 4');
    await shot('fichier-verifier');
    await press('Ajouter les 2 commandes');
    await see('2 commandes ajoutées');
    await shot('fichier-ajoute');
    await go('Voir ces commandes');
    await see('2 commandes');
    await shot('suivi');
    console.log(`ok ${width}: a file`);

    // Its unclear city is waiting for the seller
    await page.goto('/');
    await see('Informations à vérifier');
    await shot('accueil-a-verifier');
    await page.getByRole('link', { name: /^Vérifier la ville/ }).first().click();
    await page.getByLabel('Ville', { exact: true }).waitFor();
    await shot('correction');
    await page.getByLabel('Ville', { exact: true }).fill('casa');
    await press('Enregistrer la correction');
    await see('Les informations sont corrigées.');
    await see('Casablanca');
    await page.goto('/');
    assert.equal(await page.getByText('Informations à vérifier').count(), 0);
    console.log(`ok ${width}: a correction`);

    // By hand
    await page.goto('/suivi');
    await go('Ajouter une commande');
    await press('Enregistrer la commande');
    await see('Ce champ est vide.');
    await shot('main-erreurs');
    for (const [label, value] of [['Nom', 'Cliente Essai'], ['Téléphone', '06 00 00 00 02'], ['Ville', 'Agadir'], ['Adresse', '4 rue de l’Exemple'], ['Produit', 'Montre'], ['Montant total en dirhams', '1 249,50']]) {
        await page.getByLabel(label, { exact: true }).fill(value);
    }
    await page.getByRole('checkbox', { name: /Déjà payée/ }).check();
    await shot('main');
    await press('Enregistrer la commande');
    await see('La commande est enregistrée.');
    await see('Déjà payée à la boutique');
    await shot('main-commande');
    console.log(`ok ${width}: by hand`);

    // An automation for only one of them
    await page.goto('/automatisations/nouvelle');
    await press(/^Remercier le client après la livraison/);
    await page.locator('[data-part=stores]').click();
    const panel = page.locator('#panel');
    await panel.getByRole('radio', { name: 'Seulement certaines' }).check();
    await panel.getByRole('checkbox').first().waitFor();
    await panel.getByRole('checkbox', { name: 'Ma fausse boutique' }).check();
    await page.locator('[data-summary]', { hasText: 'pour Ma fausse boutique' }).waitFor();
    await shot('automatisation');
    await panel.getByRole('button', { name: 'Terminé' }).click();
    console.log(`ok ${width}: an automation for one store`);

    // Disconnect: the orders stay
    await page.goto('/reglages/connexions');
    await shot('reglages');
    await go('Gérer Ma fausse boutique');
    await press('Déconnecter');
    await see('Plus aucune commande n’arrivera de cette boutique.');
    await press('Oui, déconnecter');
    await see('Ma fausse boutique est déconnectée.');
    await page.goto('/suivi');
    await see('8 commandes');
    console.log(`ok ${width}: disconnected, its orders stay`);
}

try {
    await Promise.all([scenario(375, { hasTouch: true, isMobile: true }), scenario(1280)]);
    console.log('PASS');
} finally {
    await browser.close();
}
