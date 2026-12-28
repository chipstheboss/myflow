<?php

return [
    'skip' => 'Aller au contenu',
    'copy' => 'Copier',
    'copied' => 'Copié',
    'cancel' => 'Annuler',
    'close' => 'Fermer',
    'reload' => 'Recharger la page',
    'choose' => 'Choisir…',
    'loading' => 'Chargement…',
    'step' => 'Étape :step sur :total',
    'pages' => ['label' => 'Pages', 'previous' => 'Précédent', 'next' => 'Suivant', 'here' => 'Page :page sur :last'],
    'nav' => [
        'label' => 'Menu principal',
        'home' => 'Accueil',
        'orders' => 'Commandes',
        'automations' => 'Automatisations',
        'messages' => 'Messages',
        'connections' => 'Connexions',
        'settings' => 'Paramètres',
        'more' => 'Plus',
    ],
    'journey' => [
        'label' => 'Parcours de la commande',
        'done' => 'terminé',
        'current' => 'en cours',
        'problem' => 'problème',
        'skipped' => 'pas fait',
        'ended' => 'arrêtée ici',
        'next' => 'à venir',
    ],
    // What happened, then what to do.
    'problem' => [
        'title' => 'Cette action n’a pas marché',
        'expired' => 'Vous êtes resté longtemps sans rien faire, et la page n’est plus à jour. Rechargez-la, puis recommencez.',
        'busy' => 'Il y a eu trop de demandes à la suite. Attendez une minute, puis recommencez.',
        'server' => 'Nous avons un problème de notre côté. Rechargez la page. Si cela continue, réessayez dans quelques minutes.',
        'offline' => 'Votre téléphone n’arrive pas à nous joindre. Vérifiez votre connexion internet, puis recommencez.',
    ],
    'page_error' => [
        403 => ['Cette page n’est pas pour vous', 'Elle est réservée à l’équipe de MyFlow. Revenez à l’accueil pour retrouver vos commandes.'],
        404 => ['Cette page n’existe pas', 'L’adresse a peut-être changé. Revenez à l’accueil pour retrouver vos commandes.'],
        419 => ['Cette page n’est plus à jour', 'Vous êtes resté longtemps sans rien faire. Revenez à l’accueil, puis recommencez.'],
        429 => ['Trop de demandes à la suite', 'Attendez une minute, puis revenez à l’accueil.'],
        500 => ['Nous avons un problème', 'Cela vient de nous, pas de vous. Réessayez dans quelques minutes.'],
        503 => ['MyFlow revient bientôt', 'Nous faisons une mise à jour. Réessayez dans quelques minutes.'],
    ],
    'back_home' => 'Revenir à l’accueil',
    'entry' => [
        'back' => 'Retour au site',
        'seller' => [
            'title' => 'Vos commandes avancent. Vous savez toujours où elles en sont.',
            'cards' => [['message', 'Commande confirmée', 'Le client a répondu « Oui, je confirme »'], ['box', 'Colis préparé', 'Demandé à votre livreur'], ['home', 'Commande livrée', '249,00 DH à recevoir']],
            'note' => 'Les commandes montrées ici sont des exemples.',
        ],
        'admin' => [
            'title' => 'Tous les clients de MyFlow, et ce qui les bloque.',
            'cards' => [['users', 'Clients', 'Leur configuration et leurs commandes'], ['alert', 'Erreurs', 'Ce qui s’est passé et quoi faire'], ['check', 'Problème résolu', 'Chaque action est gardée']],
            'note' => 'Cet espace est réservé à l’équipe de MyFlow.',
        ],
    ],
];
