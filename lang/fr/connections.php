<?php

return [
    'ellectroma' => 'Ellectroma',
    'ozon_express' => 'Ozon Express',
    'state' => ['none' => 'Non connectée', 'connected' => 'Connectée', 'problem' => 'Problème'],
    'state_courier' => ['none' => 'Non connecté', 'connected' => 'Connecté', 'problem' => 'Problème'],
    'problem' => [
        'bad_key' => ['La clé collée dans votre boutique n’est pas la bonne.', 'Créez une nouvelle clé, puis collez-la dans votre boutique.'],
        'bad_time' => ['L’heure de votre boutique est déréglée.', 'Demandez à la personne qui gère votre site de corriger l’heure, puis réessayez.'],
        'bad_order' => ['Une commande est arrivée, mais elle est incomplète.', 'Montrez ce message à la personne qui gère votre site.'],
        'no_order' => ['Aucune commande n’est arrivée.', 'Vérifiez que l’adresse et la clé sont bien collées dans votre boutique. Réessayez, puis passez une nouvelle commande d’essai.'],
        'rejected' => ['Ozon Express n’a pas reconnu cette clé.', 'Copiez-la de nouveau depuis votre compte Ozon Express, puis collez-la ici.'],
        'unavailable' => ['Ozon Express ne répond pas.', 'Votre clé est enregistrée. Réessayez dans quelques minutes.'],
    ],
];
