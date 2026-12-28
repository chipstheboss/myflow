<?php

// Copied into a seller's automation when it is chosen. The words in {…} are replaced for each order.
// WhatsApp refuses a text that starts or ends with one of them.
return [
    'yes' => 'Oui, je confirme',
    'no' => 'Non, j’annule',
    'change' => 'Changer de produit',
    'call' => 'Appelez-moi',
    'confirm' => 'Bonjour {client}, ici {boutique}. Confirmez-vous votre commande {commande} de {total} pour que nous la préparions ?',
    'confirm_details' => 'Bonjour {client}, merci pour votre commande chez {boutique} : {produit}, {total}, livraison à {ville}. Vous confirmez ?',
    'reminder' => 'Bonjour {client}, nous attendons votre réponse pour préparer la commande {commande} de {total}. La confirmez-vous ?',
    'out_for_delivery' => 'Bonjour {client}, votre colis {boutique} est en route. Préparez {total} pour le livreur.',
    'thanks' => 'Merci {client} pour votre commande chez {boutique}. À bientôt !',

    'hello' => 'Bonjour {client}, ici {boutique}. Votre commande {commande} est bien arrivée chez nous.',
    'after_cancel' => 'Bonjour {client}, votre commande {commande} est annulée. {boutique} vous dit à bientôt !',
    'parcel_created' => 'Bonjour {client}, votre commande {commande} est prête. Votre numéro de suivi : {suivi}. À bientôt !',
    'failed' => 'Bonjour {client}, le livreur n’a pas pu vous remettre votre colis {boutique}. Quand êtes-vous disponible ?',
    'returned' => 'Bonjour {client}, votre colis {boutique} nous est revenu. Souhaitez-vous le recevoir à nouveau ?',

    // When the order does not say it. Must still make a sentence.
    'missing' => [
        'client' => 'cher client',
        'boutique' => 'notre boutique',
        'commande' => 'en cours',
        'produit' => 'votre article',
        'total' => 'le montant prévu',
        'ville' => 'votre ville',
        'livreur' => 'notre livreur',
        'suivi' => 'bientôt disponible',
    ],
    'missing_for_seller' => [
        'client' => 'un client sans nom',
        'boutique' => 'votre boutique',
        'commande' => 'sans numéro',
        'produit' => 'un produit sans nom',
        'total' => 'un montant inconnu',
        'ville' => 'une ville inconnue',
        'livreur' => 'votre livreur',
        'suivi' => 'pas encore connu',
    ],

    // Shown to the seller
    'alert_order' => 'Regardez la commande {commande} de {client}.',
    'alert_no_answer' => '{client} ne répond pas pour la commande {commande}. Appelez ce client.',
    'alert_delivery_failed' => 'La livraison de la commande {commande} a échoué. Appelez {client} pour savoir pourquoi.',
];
