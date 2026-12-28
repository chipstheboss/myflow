<?php

return [
    'state' => ['none' => 'Non connectée', 'connected' => 'Connectée', 'problem' => 'Problème'],
    'state_courier' => ['none' => 'Non connecté', 'connected' => 'Connecté', 'problem' => 'Problème'],
    'problem' => [
        'bad_key' => ['La clé collée dans votre boutique n’est pas la bonne.', 'Créez une nouvelle clé, puis collez-la dans votre boutique.'],
        'bad_time' => ['L’heure de votre boutique est déréglée.', 'Demandez à la personne qui gère votre site de corriger l’heure, puis réessayez.'],
        'bad_order' => ['Une commande est arrivée, mais elle est incomplète.', 'Montrez ce message à la personne qui gère votre site.'],
        'no_order' => ['Aucune commande n’est arrivée.', 'Vérifiez que l’adresse et la clé sont bien collées dans votre boutique. Réessayez, puis passez une nouvelle commande d’essai.'],
        'no_import' => ['Nous n’avons pas pu reprendre les commandes de :name.', 'Vos nouvelles commandes arrivent toujours. Réessayez dans quelques minutes.'],
        'status_refused' => [':name refuse nos nouvelles sur vos commandes.', 'Les commandes arrivent toujours. Vérifiez l’adresse avec la personne qui gère votre site, puis enregistrez-la de nouveau.'],
        'status_silent' => [':name ne répond plus à nos nouvelles sur vos commandes.', 'Nous réessayons tout seuls pendant 24 heures. Si votre site marche, vérifiez l’adresse enregistrée.'],
        'rejected' => [':name n’a pas reconnu vos informations.', 'Copiez-les de nouveau depuis votre compte chez ce livreur, puis collez-les ici.'],
        'unavailable' => [':name ne répond pas.', 'Votre clé est enregistrée. Réessayez dans quelques minutes.'],
        'wa_rejected' => ['WhatsApp n’a pas reconnu votre clé d’accès.', 'Refaites l’étape 4 du guide, puis collez la nouvelle clé.'],
        'wa_number' => ['Ces numéros ne vont pas ensemble.', 'Refaites l’étape 2 du guide : copiez de nouveau l’identifiant du téléphone et celui du compte WhatsApp.'],
        'wa_pin' => ['Votre numéro n’est pas encore ouvert, ou son code est faux.', 'Écrivez un code de 6 chiffres. Si votre numéro en a déjà un, donnez celui-là.'],
        'wa_payment' => ['WhatsApp bloque vos messages : il manque un moyen de paiement.', 'Ajoutez une carte dans votre compte WhatsApp, chez Meta. Revenez ensuite ici et vérifiez de nouveau.'],
        'wa_restricted' => ['Meta a bloqué votre compte WhatsApp.', 'Ouvrez votre compte chez Meta pour lire pourquoi. Revenez ensuite ici et vérifiez de nouveau.'],
        'wa_secret' => ['Les réponses de vos clients n’arrivent pas : la clé secrète est fausse.', 'Refaites l’étape 3 du guide, puis collez de nouveau la clé secrète.'],
        'busy' => [':name nous demande de patienter.', 'Votre clé est enregistrée. Attendez une minute, puis réessayez.'],
    ],
];
