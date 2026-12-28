# Screens

Built so far: sign-up, sign-in, the guided setup, automations, the test mode, **Accueil**, **Suivi** and the order page. The five menu pages exist in a simple form. The other screens are planned. For built screens, the text in `lang/fr` is the reference.

## Rules for every screen

- Designed for a 360 px wide phone first. One column, one main button, large enough to press with a thumb.
- The menu has five items and never more: **Accueil**, **Suivi**, **Automatisations**, **Messages** and **Réglages**. It is a bar at the bottom on phones and a side menu from 768 px. It is hidden during the guided setup, which shows one task at a time.
- A status always has a word and an icon, never only a color.
- One main (solid, nearly black) button per screen. An empty page gives the benefit in one sentence and one button to start.
- Errors say what happened and what to do next. Technical details appear only in "Avancé".
- Anything simulated carries the label **Test**.

### Look

The idea is a parcel's route: solid teal for the road already travelled, a yellow stop for where things are now, dots for the road ahead. It appears in the order journey, the setup steps, waiting and empty pages. Every color, text size, space and corner is set once in `resources/css/app.css`. `/composants` shows all components, in development only.

### Words shown to the seller

| Status in the code | Text |
| --- | --- |
| `received` | Reçue |
| `awaiting_reply` | En attente de réponse |
| `to_call` | À appeler |
| `confirmed` | Confirmée |
| `cancelled` | Annulée |
| `parcel_created` | Colis préparé |
| `shipped` | Expédiée |
| `out_for_delivery` | En livraison |
| `delivered` | Livrée |
| `refused` | Livraison échouée |
| `returned` | Retournée |

"À vérifier" is a warning added to a status, not a status.

## 0. Site public

At `/` for a visitor. A logged-in seller gets **Accueil** at the same address (`ShowSite`).

- **Built so far:** the home page and Tarifs (`/tarifs`): three packs, Départ, Croissance and Pro, then a table with all the options or only the differences. The packs only describe: nothing in the app limits a seller to one.
- **Look:** the colors and font of the app, with larger sizes, in `resources/css/site.css`. Its pieces are in `components/site`.
- **Home page:** the promise, with "Créer mon compte", "Voir les tarifs" and "Se connecter", then the problem, the solution, the three packs, and each function in detail.
- **To supply:** everything marked `[PLACEHOLDER : …]` on the page, listed in `todo` in `lang/fr/site.php`.
- **Pictures:** `public/site` holds real screens with fake orders, taken by `tracking.mjs`.

## 1. Inscription et connexion

- **Shows:** name, email, password. Links to sign in and to reset the password.
- **Main button:** "Créer mon compte"
- **Error:** "L’adresse ou le mot de passe est incorrect. Vérifiez les deux, puis réessayez." It never says which one is wrong.
- **Then:** both open **Accueil**, even before the setup is finished.

## Configuration guidée

Opened from **Accueil** with "Commencer", then "Reprendre" until it is finished. It is never forced. Each step is saved, and the seller can leave with "Continuer plus tard" and return to the same step.

1. **Votre boutique:** name, city, phone.
2. **D'où viennent vos commandes ?** One card each: "Mon propre site", "Un fichier Excel ou Google Sheets", "À la main" and "Boutique Démo", which carries **Test**. For a site, the address and secret key are ready to copy, then "Vérifier la connexion" waits for a test order. The key is shown once, on the visit that creates it. Once connected, the next step opens by itself. "J'utilise une autre plateforme" records the platform's name.
3. **Connecter votre société de livraison:** cards with a search. The fields appear only after choosing, each with one sentence on where to find it, then "Vérifier". Simulated companies carry **Test**. "Ma société n'est pas dans la liste" records the company's name.
4. **Votre première automatisation:** three cards, with "Confirmer puis expédier" already chosen. "Continuer" also starts the test.
5. **Faire un essai:** the seller answers for a fake customer, then "Activer l'automatisation".

The end is a success screen: what is on, the state of both connections, and that messages and parcels are simulated. If the store is missing, its main button connects it.

Steps 2 and 3 can be skipped with "Je le ferai plus tard". "Confirmer puis expédier" cannot be turned on before a delivery company is connected. After connecting it, the seller returns to the finished test.

**Presses:** 10 from step 1 to the success screen. `setup.mjs` counts them and fails if one is added.

## 2. Accueil

It answers "What must I do now?" before showing figures.

- **À traiter:** customers to call, changes asked by the store, phones and cities to check, unknown cities, messages, failed deliveries, parcels to check, delivery company, and the seller's own alerts. Each group shows 3 orders and how many are left. A connection with a problem comes first.
- **Before the setup is finished:** a card at the top starts or resumes it.
- **Nothing to do:** "Tout est à jour."
- **Ce que vous pouvez faire:** every function in four groups (orders, customers, delivery, account), each with its icon and one sentence. "Envoyer un fichier" appears when the seller works with files, and the demo page when it is on.
- **Argent encore à recevoir:** delivered orders not marked as paid, with a link to mark them.
- **Rates:** confirmation, delivery and return, for 7, 30 or 90 days or since the beginning. Each shows its formula and its two numbers: "203 livrés sur 270 terminés".
- **Results:** by delivery company, city (5), product (5) and automation.
- **Too little:** "Pas encore de données" under 5 orders. Test orders are never counted, and the page says so.

## 3. Suivi

- **Shows:** cards on phones and tablets, a table on computers, 20 orders per page. Each has the journey: Reçue → Confirmée → Expédiée → En livraison → Livrée.
- **Other endings:** Annulée, Échouée and Retournée replace the last stop, with their own icon and word.
- **Search:** name, phone, order number or tracking number, with or without accents and spaces.
- **Adding orders:** "Ajouter une commande", and "Envoyer un fichier" when the seller works with files. A file is read and shown first, with the refused lines and why. Then the seller chooses: only add the orders, or also start the automations.
- **Filters:** status, store (when there are several), city, delivery company, dates and money. They stay in the page's address, for the "back" button.
- **No result:** "Aucune commande trouvée" with a button to clear everything.

## 4. Page d'une commande

- **Top:** number, status, then "Confirmer la commande", "Appeler le client" and "Annuler la commande". Confirming and cancelling ask first. Cancelling is possible until the parcel is created.
- **À traiter:** what is wrong and what to do, with "Réessayer" when it is safe.
- **Uncertain parcel:** MyFlow asks the company first. If it cannot, the seller types the tracking number they found, or confirms that the parcel does not exist.
- **Uncertain message:** never offered again, because the customer may have received it.
- **Journey:** the five stops from top to bottom with their dates and what happened. "Le livreur ne l'a pas signalé" when a company skipped one.
- **Below:** customer, products, delivery, money received or not, messages, and what each automation did in plain French.

- **Corriger ces informations:** name, phone, city and address, until the parcel exists. What was waiting then continues.
- **Lancer mes automatisations:** for an order that was only added, after a confirmation.

The page refreshes by itself, faster while something is happening.

## 5. Automatisations

- **Shows:** each automation with its name, one sentence, its switch and how many real or demo orders it handled. The guided setup's test is not counted. "Brouillon" means never turned on. "Changements à appliquer" means it runs with its old version.
- **Actions:** "Modifier", "Dupliquer" (the copy is off) and "Supprimer", with a confirmation.
- **Switch:** if something is missing, it stays off and the editor opens with the problems.
- **Two questions:** turning on an automation that asks new orders stops the other one, and says so.
- **Button:** "Créer une automatisation"

"Créer" shows five cards, then a small "Partir de zéro".

| Name | What it does |
| --- | --- |
| Confirmer puis expédier | Asks the customer, then prepares the parcel if they say yes |
| Relancer un client qui ne répond pas | Reminder after 3 hours, then "À appeler" 3 hours later |
| Prévenir le client que son colis arrive | Message when the parcel is out for delivery, with the amount to prepare |
| M'alerter quand une livraison échoue | Adds the order to "À traiter" |
| Remercier le client après la livraison | Message 2 hours after the delivery |

## 6. Éditeur simple

A vertical list that reads like a sentence. No canvas and nothing to code.

1. **Quand:** one of nine moments, from "Une commande arrive" to "Le colis est retourné".
2. **Pour** (shown with several stores): all of them, even future ones, or only some.
3. **Seulement si** (hidden until added): amount, city, product or status. All conditions must be true.
4. **Alors:** up to 8 steps: ask the customer, send a message, wait, ship, change the status, alert the seller. Only the steps possible after the chosen moment are offered.

- **Changing a part:** tapping it opens a small window, already filled in, such as 2 hours for a wait.
- **Order:** up and down buttons, or drag with the dots.
- **Texts:** the text on one side and a phone preview on the other, or two tabs, "Texte" and "Aperçu", below 768 px. The order's details are buttons that add [nom du client] or [montant]. The delivery company and tracking number are offered once the parcel exists. A counter shows the length, up to 1 000. "Choisir un texte prêt" offers French and Darija, with "À relire" on Darija, and "Reprendre mon texte" goes back. WhatsApp's own rules for texts are not confirmed yet.
- **Answer buttons:** yes, no, and an optional third one such as "Appelez-moi".
- **Expédier:** the usual company, or another connected one. With none, it explains why and links to the setup.
- **"En résumé":** the whole automation in French, from what is saved.
- **Saving:** automatic. An active automation keeps its old version until "Appliquer les changements". "Abandonner mes changements" goes back to it.
- **Problems:** shown after "Activer", in a list and beside each part, with "Corriger" to open it.

## 7. Mode test

Opened with "Tester", on each automation in the list and in the editor. If a text or a time is missing, the editor opens with what to fill in.

- **Banner:** "Tout est faux ici", with **Test**. It tests the latest changes, even before they are applied.
- **Fausse commande:** name, product, amount, city and address can be changed or emptied. The phone is fake and fixed, so no real one can be typed.
- **Ce qui se passe:** the automation from top to bottom. Each step says what it did, with the text and its buttons. A condition that stops says what the order has instead: "Condition non remplie : cette commande est à 249,00 DH."
- **Client:** the buttons of the question, and "Il ne répond pas" when a wait is running.
- **Faux colis:** "Le livreur le ramasse", "Il part en livraison", then "Il est livré" or "La livraison échoue".
- **End:** "Le test est terminé." with "Recommencer" and "Changer la fausse commande".

## 8. Messages

What customers received, newest first, with the customer and order number. Simulated messages carry **Test**. The first version is built.

## 9. Connexions

Opened from **Réglages**.

- **Paste and save** (`ConnectKeys`): the page starts with "Votre site" and "Votre livreur". Each takes a key and "Enregistrer". A website then gets the address to paste in its settings, until its first order arrives. The key field of the delivery company is always visible: the key can be pasted before or after choosing the company, which then checks it. "Changer la clé" replaces a key in the same place. A key from Shopify, YouCan or WooCommerce cannot be read yet, and the page says so.
- **Shows:** each store and each delivery company, as "Connectée", "Non connectée" or "Problème", with the time of the last exchange. WhatsApp is shown the same way, with a link to its page.
- **Stores:** "Ajouter une boutique" opens the cards of step 2. A store's page has its name, its address and key, the orders of the last 30 days if it can give them, the address that receives the statuses, and "Déconnecter", which keeps its orders. "Créer une nouvelle clé" asks first, because the old one stops working.
- **Delivery companies:** the connected ones, with "Habituel" on the default one, then "Ajouter un livreur". Its page shows the state, the access details half hidden, "Remplacer mes accès", "En faire mon livreur habituel" and "Déconnecter".
- **List of companies:** each one with its logo. Those not connected yet are under "Pas encore disponibles", without a key field: "Je l’utilise" records the request.
- **Choix du livreur:** the usual company, then another one for some cities. If a company has a problem, the order waits.
- **Villes à reconnaître:** one card per city, with the company's list. The most similar names come first, but the seller always chooses. Waiting orders then continue. A choice can be corrected later.
- **Démonstration:** not a seller's screen. It is clearly labelled and off in production.
- **Problem:** "Nous n'arrivons plus à joindre votre boutique. Vos commandes déjà reçues sont en sécurité."
- **Disconnect:** asks first. The access details are erased and the parcels stay in Suivi, without news until the company is connected again. No other company takes the orders by itself: they wait for the seller's choice.

## 10. Avancé

The only page where technical words are allowed. It is opened from the bottom of **Réglages**, with "Cette page est destinée à la personne qui gère votre site."

- **Shows:** connection address, renewal of the secret, recent exchanges with date, result, error code and number of tries.
- **Never shows:** full secrets, or another seller's data.

## Demo path

1. Turn on "Confirmer sur WhatsApp" and "Envoyer au livreur".
2. Place a fake order with "Boutique Démo", or in the Ellectroma copy once it is connected.
3. Open its journey, reply "Oui" and watch the parcel being prepared.
4. Move the delivery forward to "Livrée".
5. Show the figures on **Accueil**.

## Administration

At `/administration`, for the admin only, with its own login and no link from the clients' pages.

A menu: Clients, Erreurs with the number of unresolved ones, and "Se déconnecter".

- **Clients:** every client, newest first: shop, name, email, sign-up date, status, number of real orders and connections to check. A search by name, shop or email. The shop opens its page.
- **Status:** "Actif" (setup finished, or an automation on and a real order received), "Configuration en cours", "Bloqué à l'étape X : reason" or "Accès bloqué".
- **One client** (`/administration/clients/{number}`): account, unresolved errors (10, then a link to all), connections with their last successful activity and last error, orders today and over 7 days, confirmation rate (nothing under 5 orders), failed messages, last order received, then the 20 last orders and messages. Fake orders are listed with "Test" and never counted. Of a customer, only the name and the city.
- **Erreurs** (`/administration/erreurs`): the errors of every shop, newest first, 20 per page: type, shop, what happened, what to do, date, number of tries. Five types: Message non envoyé, Connexion perdue, Commande mal reçue, Livraison pas à jour, Colis non créé. Filters by state, shop, type and period stay in the address. Only the unresolved ones at first.
- **Actions:** "Réessayer" (only when a new try can help, off while it runs), "Marquer comme résolu" and "Bloquer", both after a confirmation, and "Débloquer".
- **Blocked client:** returns to the login page, which says "Votre compte est bloqué. Contactez MyFlow pour le rouvrir."

## Mon WhatsApp (`/reglages/whatsapp`)

- **Opened from:** Accueil, Réglages, the last screen of the setup (never an extra press in the setup) and the alerts of waiting messages.
- **Guide:** four steps on Meta's site, with the names of its buttons in English as in its documentation, then one form for what was copied. A saved value is never shown again. The guide comes back when a problem refers to one of its steps.
- **Last step:** an address and a code to paste at Meta. The page changes by itself when Meta has checked them.
- **Messages:** each text of the automations that are on, as "WhatsApp relit ce message", "Accepté" or "Refusé", with a link to choose another one.
- **Changer de produit:** the third answer of a question. The order goes to "À appeler"; on its page, "Changer le produit" replaces the product, quantity and amount until a parcel exists. The seller, or the customer's "oui", then confirms it.
