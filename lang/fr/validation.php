<?php

// Only the rules used on the seller's screens.
return [
    'required' => 'Remplissez ce champ.',
    'string' => 'Ce texte n’est pas valable.',
    'email' => 'Écrivez une adresse e-mail complète, comme nom@exemple.com.',
    'lowercase' => 'Écrivez l’adresse e-mail en minuscules.',
    'max' => ['string' => 'Ce texte est trop long (:max caractères au maximum).'],
    'min' => ['string' => 'Écrivez au moins :min caractères.'],
    'in' => 'Choisissez une des propositions.',
    'custom' => [
        'email' => ['unique' => 'Un compte existe déjà avec cette adresse. Connectez-vous.'],
        'shopName' => ['required' => 'Écrivez le nom de votre boutique.'],
        'shopCity' => ['required' => 'Écrivez votre ville.'],
        'shopPhone' => [
            'required' => 'Écrivez votre numéro de téléphone.',
            'regex' => 'Écrivez un numéro marocain, comme 06 12 34 56 78.',
        ],
        'courierKey' => ['required' => 'Collez la clé de votre compte Ozon Express.'],
    ],
];
