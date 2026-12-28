<?php

// Only the rules used on the seller's screens. Each one says what happened, then what to do.
return [
    'required' => 'Ce champ est vide. Remplissez-le pour continuer.',
    'string' => 'Ce texte n’est pas lisible. Écrivez-le de nouveau.',
    'email' => 'Cette adresse est incomplète. Écrivez-la comme nom@exemple.com.',
    'lowercase' => 'Cette adresse contient des majuscules. Écrivez-la en minuscules.',
    'max' => ['string' => 'Ce texte est trop long. Gardez :max caractères au maximum.'],
    'min' => ['string' => 'Ce texte est trop court. Écrivez au moins :min caractères.'],
    'in' => 'Ce choix n’existe pas. Choisissez une des propositions.',
    'custom' => [
        'email' => ['unique' => 'Un compte existe déjà avec cette adresse. Connectez-vous, ou utilisez une autre adresse.'],
        'password' => ['min' => ['string' => 'Ce mot de passe est trop court. Écrivez au moins :min caractères.']],
        'shopPhone' => ['regex' => 'Ce numéro n’est pas marocain. Écrivez-le comme 06 12 34 56 78.'],
        'total' => ['regex' => 'Ce montant n’est pas lisible. Écrivez-le en chiffres, par exemple 249,50.'],
        'quantity' => ['regex' => 'Écrivez un nombre entre 1 et 999.'],
        'form.total' => ['required' => 'Le montant est vide. Écrivez un montant en chiffres, par exemple 300.', 'regex' => 'Ce montant n’est pas lisible. Écrivez-le en chiffres, par exemple 249,50.'],
        'siteKey' => ['required' => 'La clé manque. Copiez-la depuis votre site, puis collez-la ici.', 'min' => ['string' => 'Cette clé est trop courte pour protéger vos commandes. Il faut au moins :min caractères : vérifiez que vous l’avez copiée en entier.'], 'regex' => 'Cette clé contient un espace. Copiez-la de nouveau, sans rien autour.'],
        'company' => ['required' => 'Aucun livreur n’est choisi. Choisissez-en un dans la liste.'],
        'access.key' => ['required' => 'La clé manque. Copiez-la depuis votre compte, puis collez-la ici.'],
        'access.public_key' => ['required' => 'La clé publique manque. Copiez-la depuis votre compte chez ce livreur, puis collez-la ici.'],
        'access.pickup_city' => ['required' => 'La ville de ramassage manque. Écrivez la ville où ce livreur vient chercher vos colis.'],
        'access.customer_number' => ['required' => 'Le numéro client manque. Copiez-le depuis votre compte chez ce livreur, puis collez-le ici.'],
        'access.number_id' => ['required' => 'L’identifiant du numéro manque. Copiez-le à l’étape 2 du guide.', 'regex' => 'Cet identifiant ne contient que des chiffres. Copiez-le de nouveau à l’étape 2 du guide.'],
        'access.account_id' => ['required' => 'L’identifiant du compte manque. Copiez-le à l’étape 2 du guide.', 'regex' => 'Cet identifiant ne contient que des chiffres. Copiez-le de nouveau à l’étape 2 du guide.', 'different' => 'C’est le même que l’identifiant du numéro. Copiez l’autre, à l’étape 2 du guide.'],
        'access.secret' => ['required' => 'La clé secrète manque. Copiez-la à l’étape 3 du guide.'],
        'access.pin' => ['regex' => 'Ce code doit avoir 6 chiffres. Écrivez-le de nouveau.'],
        'choice.*' => ['required' => 'Aucune ville n’est choisie. Choisissez-en une dans la liste.'],
        'cityCompany' => ['required' => 'Aucun livreur n’est choisi. Choisissez-en un dans la liste.'],
        'usual' => ['required' => 'Aucun livreur n’est choisi. Choisissez-en un.'],
    ],
];
