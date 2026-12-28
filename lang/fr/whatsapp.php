<?php

// The names between « » are the ones of Meta's site in English, as written in its documentation.
return [
    'title' => 'Mon WhatsApp',
    'intro' => 'Vos clients reçoivent vos messages de votre propre numéro. Comptez environ une demi-heure, une seule fois.',
    'checking' => 'Nous vérifions avec WhatsApp…',
    'almost' => 'Vos informations sont bonnes. Il reste une dernière étape.',
    'check_again' => 'Vérifier de nouveau',
    'replace' => 'Changer mes informations',
    'guide' => [
        'title' => 'Le guide, étape par étape',
        'intro' => 'WhatsApp appartient à Meta, comme Facebook. Tout se passe sur le site de Meta, plus facile à utiliser sur un ordinateur. Selon votre langue, les noms des boutons peuvent changer un peu.',
        'before' => 'Avant de commencer',
        'needs' => [
            'Un compte Facebook.',
            'Un numéro de téléphone pour votre boutique. S’il sert déjà sur WhatsApp, supprimez d’abord ce compte WhatsApp, ou prenez un autre numéro.',
            'Une carte bancaire : Meta fait payer certains messages. MyFlow ne touche rien.',
        ],
        'steps' => [
            [
                'title' => 'Créez votre espace chez Meta',
                'do' => [
                    'Ouvrez le site avec le lien ci-dessous et connectez-vous avec Facebook.',
                    'Appuyez sur « Create App » et donnez le nom de votre boutique.',
                    'Choisissez « Connect with customers through WhatsApp ».',
                    'Choisissez votre entreprise, ou créez-la, puis terminez.',
                ],
                'link' => ['Ouvrir le site de Meta', 'https://developers.facebook.com/apps'],
            ],
            [
                'title' => 'Ajoutez votre numéro',
                'do' => [
                    'Ouvrez « API Setup ».',
                    'Créez votre compte WhatsApp, puis ajoutez votre numéro. Meta vous envoie un code par SMS ou par appel.',
                    'Copiez le « Phone number ID » dans la première case, en bas de cette page.',
                    'Copiez le « WhatsApp Business Account ID » dans la deuxième case.',
                ],
            ],
            [
                'title' => 'Copiez la clé secrète',
                'do' => [
                    'Ouvrez « App settings », puis « Basic ».',
                    'À côté de « App secret », appuyez sur « Show ».',
                    'Copiez-la dans la troisième case.',
                ],
            ],
            [
                'title' => 'Créez votre clé d’accès',
                'do' => [
                    'Ouvrez les réglages de votre entreprise avec le lien ci-dessous, puis « System users ».',
                    'Appuyez sur « Add » pour créer un utilisateur.',
                    'Appuyez sur « Assign assets ». Donnez-lui votre application avec « Manage app », puis votre compte WhatsApp avec le contrôle total.',
                    'Appuyez sur « Generate token » et choisissez votre application. Pour la durée, prenez « Never » si Meta le propose : sinon, il faudra refaire cette étape à la date choisie.',
                    'Cochez « business_management », « whatsapp_business_messaging » et « whatsapp_business_management ».',
                    'Copiez la clé dans la quatrième case. Meta ne la montre qu’une fois.',
                ],
                'link' => ['Ouvrir les réglages de mon entreprise', 'https://business.facebook.com/settings'],
            ],
        ],
    ],
    'form' => [
        'title' => 'Collez ici ce que vous avez copié',
        'keep' => 'Remplissez seulement ce qui change. Une case vide garde ce que vous aviez donné.',
        'number_id' => ['Identifiant du numéro', '« Phone number ID » : ce n’est pas votre numéro de téléphone.'],
        'account_id' => ['Identifiant du compte WhatsApp', '« WhatsApp Business Account ID ».'],
        'secret' => ['Clé secrète', '« App secret », à l’étape 3.'],
        'key' => ['Clé d’accès', 'La longue clé de l’étape 4.'],
        'pin' => ['Code de 6 chiffres', 'Choisissez 6 chiffres et gardez-les. Si votre numéro a déjà un code chez WhatsApp, écrivez celui-là.'],
        'save' => 'Vérifier et continuer',
    ],
    'last' => [
        'title' => 'Dernière étape : recevoir les réponses',
        'steps' => [
            'Chez Meta, ouvrez votre application, puis « Use cases », « Customize » et « Configuration ».',
            'Collez l’adresse dans « Callback URL » et le code dans « Verify token », puis validez.',
            'Dans la liste en dessous, activez « messages ».',
            'Passez votre application en « Live ». Sinon, les réponses de vos clients n’arrivent pas.',
            'Dans votre compte WhatsApp, ajoutez un moyen de paiement.',
        ],
        'address' => 'Adresse à coller',
        'code' => 'Code à coller',
        'wait' => 'Cette page change toute seule quand Meta a vérifié l’adresse.',
    ],
    'texts' => [
        'title' => 'Les messages de vos clients',
        'intro' => 'WhatsApp relit chaque message avant le premier envoi. C’est souvent rapide, mais cela peut prendre 24 heures. Nous nous en occupons : les commandes attendent, puis les messages partent seuls.',
        'waiting' => 'WhatsApp relit ce message',
        'approved' => 'Accepté',
        'rejected' => 'Refusé',
        'rejected_help' => 'Choisissez un autre modèle, ou écrivez un texte plus simple : pas de publicité, et des mots au début et à la fin.',
        'change' => 'Choisir un autre message',
        'none' => 'Votre WhatsApp est prêt. Choisissez maintenant le message que vos clients reçoivent.',
        'choose' => 'Choisir mon message',
    ],
    'disconnect' => [
        'open' => 'Déconnecter mon WhatsApp',
        'title' => 'Déconnecter votre WhatsApp ?',
        'text' => 'Vos clients ne recevront plus de messages, et leurs réponses n’arriveront plus. Les messages à envoyer attendront que vous le reconnectiez.',
        'text_early' => 'Vos informations sont effacées. Vous pourrez recommencer quand vous voulez.',
        'yes' => 'Déconnecter',
        'done' => 'Votre WhatsApp est déconnecté.',
    ],
];
