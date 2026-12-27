# Screens

Built so far: sign-up, sign-in, the guided setup and a first version of **Accueil**. The other screens are planned. For built screens, the text in `lang/fr` is the reference.

## Rules for every screen

- Designed for a 360 px wide phone first. One column, one main button, large enough to press with a thumb.
- A bar at the bottom holds **Accueil**, **Commandes**, **Automatisations** and **Réglages**. On a computer it moves to the left.
- A status always has a word and an icon, never only a color.
- Errors say what happened and what to do next. Technical details appear only in "Avancé".
- Anything simulated carries the label **Test**.

### Words shown to the seller

| Status in the code | Text |
| --- | --- |
| `received` | Nouvelle |
| `awaiting_reply` | En attente de réponse |
| `to_call` | À appeler |
| `confirmed` | Confirmée |
| `cancelled` | Annulée |
| `parcel_created` | Colis préparé |
| `shipped` | Expédiée |
| `out_for_delivery` | En cours de livraison |
| `delivered` | Livrée |
| `refused` | Refusée à la livraison |
| `returned` | Retournée |

"À vérifier" is a warning added to a status, not a status.

## 1. Inscription et connexion

- **Shows:** name, email, password. Links to sign in and to reset the password.
- **Main button:** "Créer mon compte"
- **Error:** "Adresse e-mail ou mot de passe incorrect." It never says which one is wrong.

## Configuration guidée

Opens after sign-up. Each step is saved, and the seller can leave with "Continuer plus tard" and return to the same step.

1. **Votre boutique:** name, city, phone.
2. **Connecter Ellectroma:** address and secret key to copy, then "Vérifier la connexion" waits for a test order. The key is shown once.
3. **Connecter Ozon Express:** key and optional customer number, then "Vérifier".
4. **Votre première automatisation:** three cards, with "Confirmer puis expédier" already chosen.
5. **Faire un essai:** a fake order, then "Activer l'automatisation".

Steps 2 and 3 can be skipped with "Je le ferai plus tard". "Confirmer puis expédier" cannot be turned on before Ozon Express is connected.

## 2. Accueil

The dashboard. It answers "What must I do now?" before showing figures.

- **Top:** "À faire", with orders to call, orders to check and connections with a problem. Each line opens the right screen.
- **Below:** for today, 7 days or 30 days: commandes reçues, confirmées, livrées, retournées, and the value of delivered orders in DH. Test orders are never counted.
- **First visit:** three steps: "Connectez votre boutique", "Connectez votre livreur", "Activez une automatisation", then "Faire un essai".
- **Nothing to do:** "Tout est à jour."

## 3. Commandes

- **Shows:** one card per order with number, customer, city, amount, status and time.
- **Search:** by number, name or phone. Filters: "À traiter", "En livraison", "Terminées", "Toutes".
- **Empty:** "Aucune commande pour le moment. Elles apparaîtront ici dès qu'un client commande."
- **No result:** "Aucune commande trouvée." with "Effacer la recherche"

## 4. Parcours de la commande

The main screen of the demo.

- **Top:** number, current status, amount to collect, and buttons to call the customer or open WhatsApp.
- **Middle:** the journey from top to bottom: Boutique, Confirmation, Colis, Livraison. Finished steps show their time, the current step is highlighted, and later steps are grey.
- **Under each step:** what happened, in one sentence: "Message envoyé à 14:02", "Le client a confirmé à 14:10", "Boutique mise à jour".
- **Bottom:** products, address and delivery tracking number.
- **Main button:** the next useful action only: "Confirmer la commande", "Envoyer au livreur" or "Réessayer". "Annuler la commande" is separate and asks for confirmation.
- **Problem:** "Le livreur n'a pas répondu. Votre commande est bien enregistrée." with "Réessayer"
- **Uncertain parcel:** "Nous ne savons pas si le colis a été créé. Vérifiez chez Ozon Express avant de réessayer."

The page refreshes by itself.

## 5. Automatisations

- **Shows:** ready-made automations as sentences, each with an on/off switch and "Modifier".

| Name | Sentence |
| --- | --- |
| Confirmer sur WhatsApp | Quand une commande arrive, demander au client de confirmer. |
| Relancer le client | S'il ne répond pas après 3 heures, envoyer un rappel, puis m'indiquer de l'appeler. |
| Envoyer au livreur | Quand une commande est confirmée, préparer le colis chez Ozon Express. |
| Prévenir de la livraison | Quand le colis est en cours de livraison, prévenir le client. |
| Signaler un refus | Quand un client refuse son colis, l'ajouter à « À faire ». |

- **Missing connection:** the switch stays off, with "Connectez d'abord Ozon Express" and a link.
- **Button:** "Créer une automatisation"

## 6. Éditeur simple

Three blocks from top to bottom, with choices from lists. No canvas and nothing to code.

1. **Quand:** une commande arrive, est confirmée, est annulée, est en cours de livraison, est livrée, est refusée, or le client ne répond pas.
2. **Si** (optional): la ville est, le montant dépasse, le montant est inférieur à.
3. **Alors:** envoyer un message WhatsApp, envoyer au livreur, ajouter à « À faire ». Each action can wait first: "tout de suite", "après 1 heure", "après 3 heures", "le lendemain".

- **Always visible:** the whole automation as one sentence, so the seller can check it.
- **Messages:** chosen from approved texts with a preview. Free text depends on WhatsApp's rules, which are not confirmed yet.
- **Buttons:** "Faire un essai", then "Enregistrer"
- **Error:** beside the block concerned: "Choisissez au moins une action."

## 7. Mode test

- **Purpose:** see the whole journey without a real customer or parcel.
- **Start:** "Créer une commande d'essai" fills in a fake customer.
- **Then:** the normal journey screen with a **Test** banner: "Aucun message ni colis réel ne sera envoyé."
- **Controls:** "Le client répond Oui", "Le client répond Non", "Pas de réponse", then "Colis récupéré", "En cours de livraison", "Livré", "Refusé".
- **End:** "L'essai est terminé." with "Recommencer" and "Activer l'automatisation"

## 8. Connexions

Opened from **Réglages**.

- **Shows:** Ellectroma and Ozon Express, each "Connectée", "Non connectée" or "Problème", with the time of the last exchange. WhatsApp is shown as ready or not. The platform manages it, so the seller has nothing to set up.
- **Ellectroma:** "Copiez ce code et collez-le dans les réglages de votre boutique." with "Copier le code", then "Vérifier la connexion".
- **Ozon Express:** the fields depend on what Ozon Express requires, which is not confirmed yet.
- **Problem:** "Nous n'arrivons plus à joindre votre boutique. Vos commandes déjà reçues sont en sécurité."
- **Disconnect:** asks for confirmation and explains that existing orders are kept.

## 9. Avancé

The only page where technical words are allowed. It is opened from the bottom of **Réglages**, with "Cette page est destinée à la personne qui gère votre site."

- **Shows:** connection address, renewal of the secret, recent exchanges with date, result, error code and number of tries.
- **Never shows:** full secrets, or another seller's data.

## Demo path

1. Turn on "Confirmer sur WhatsApp" and "Envoyer au livreur".
2. Place an order in the Ellectroma copy with a fake customer.
3. Open its journey, reply "Oui" and watch the parcel being prepared.
4. Move the delivery forward to "Livrée".
5. Show the same status in Ellectroma, then the figures on **Accueil**.
