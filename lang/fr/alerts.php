<?php

// What happened, then what to do.
return [
    'title' => 'À traiter',
    'done' => 'C’est fait',
    'not_confirmed' => 'La commande :number n’est pas confirmée : aucun colis n’a été créé. Appelez le client pour confirmer.',
    'address_incomplete' => 'L’adresse, le nom ou le téléphone de la commande :number est incomplet : aucun colis n’a été créé. Appelez le client pour les compléter.',
    'phone_unclear' => 'Le téléphone de la commande :number n’est pas un numéro marocain. Corrigez-le, et la commande continuera.',
    'city_unclear' => 'Nous ne reconnaissons pas la ville de la commande :number. Vérifiez-la, et la commande continuera.',
    'other_currency' => 'La commande :number n’est pas en dirhams : aucun colis n’a été créé. Préparez ce colis vous-même.',
    'store_change_late' => 'Votre boutique a changé la commande :number, mais son colis existe déjà. Voyez avec le livreur.',
    'store_cancel_late' => 'Votre boutique a annulé la commande :number, mais son colis existe déjà. Annulez-le chez le livreur.',
    'city_unknown' => ':company ne reconnaît pas la ville de la commande :number : aucun colis n’a été créé. Choisissez la bonne ville, et la commande continuera.',
    'parcel_uncertain' => 'Nous ne savons pas si le colis de la commande :number a été créé chez :company. Il faut le vérifier avant de continuer.',
    'parcel_after_cancel' => 'La commande :number a été annulée pendant la création du colis. Annulez aussi le colis chez :company.',
    'parcel_refused' => ':company refuse le colis de la commande :number. Vérifiez l’adresse avec le client, puis ouvrez la commande pour réessayer.',
    'courier_missing' => ':company n’est pas connecté : le colis de la commande :number attend. Connectez-le, et la commande continuera.',
    'courier_rejected' => ':company refuse votre clé : le colis de la commande :number attend. Corrigez la clé, et la commande continuera.',
    'links' => ['phone_unclear' => 'Corriger le téléphone', 'city_unclear' => 'Vérifier la ville', 'city_unknown' => 'Choisir la ville', 'courier_missing' => 'Connecter un livreur', 'courier_rejected' => 'Corriger la clé'],
    'call_asked' => 'Le client de la commande :number veut vous parler avant de décider. Appelez-le.',
    'message_uncertain' => 'Nous ne savons pas si le message de la commande :number est arrivé. Il ne sera pas renvoyé : appelez le client si besoin.',
    'message_limit' => 'Le client de la commande :number a déjà reçu 5 messages. Nous n’en enverrons plus : appelez-le si besoin.',
    'message_failed' => 'Un message de la commande :number n’a pas marché après plusieurs essais : il n’est pas parti. Ouvrez la commande pour réessayer.',
    'parcel_failed' => 'Le colis de la commande :number n’a pas marché après plusieurs essais. Ouvrez la commande pour réessayer.',
    'step_failed' => 'Une étape de la commande :number n’a pas marché après plusieurs essais. Traitez cette commande vous-même.',
];
