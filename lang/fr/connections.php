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
        'busy' => [':name nous demande de patienter.', 'Votre clé est enregistrée. Attendez une minute, puis réessayez.'],
    ],
];
