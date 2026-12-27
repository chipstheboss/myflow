<?php

return [
    'title' => 'Vos résultats',
    'nothing' => 'Pas encore de données',
    'nothing_text' => 'Vos résultats apparaîtront avec vos premières vraies commandes. Les commandes marquées « Test » ne sont jamais comptées.',
    'cash' => 'Argent encore à recevoir',
    'cash_text' => '{0} Aucune commande livrée n’attend son argent.|{1} Le total d’une commande livrée, pas encore notée comme payée.|[2,*] Le total de :count commandes livrées, pas encore notées comme payées.',
    'cash_link' => 'Voir et noter l’argent reçu',
    'period' => 'Période',
    'periods' => ['7' => '7 jours', '30' => '30 jours', '90' => '90 jours', 'tout' => 'Depuis le début'],
    'counted' => '{0} Aucune commande reçue pendant cette période.|{1} Sur 1 commande reçue pendant cette période, sans les commandes « Test ».|[2,*] Sur les :count commandes reçues pendant cette période, sans les commandes « Test ».',
    'rates' => [
        'confirmation' => ['Taux de confirmation', 'Commandes confirmées ÷ commandes reçues.', ':part confirmées sur :total reçues'],
        'delivery' => ['Taux de livraison', 'Colis livrés ÷ colis terminés.', ':part livrés sur :total terminés'],
        'return' => ['Taux de retour', 'Colis retournés ÷ colis terminés.', ':part retournés sur :total terminés'],
    ],
    'finished' => 'Un colis est terminé quand il est livré, échoué ou retourné. Ceux qui sont en route ne comptent pas encore.',
    'enough' => 'Un taux s’affiche à partir de :count commandes.',
    'by' => ['company' => 'Par livreur', 'city' => 'Par ville', 'product' => 'Par produit', 'automation' => 'Par automatisation'],
    'notes' => [
        'company' => 'Le temps de livraison va de la préparation du colis à la livraison.',
        'city' => 'Les 5 villes avec le plus de commandes.',
        'product' => 'Les 5 produits les plus commandés. Une commande de deux produits compte pour chacun.',
        'automation' => 'Commandes traitées, celles qui ont été confirmées, et celles où une étape n’a pas marché.',
    ],
    'columns' => [
        'parcels' => 'Colis', 'orders' => 'Commandes', 'confirmation' => 'Confirmation', 'delivery' => 'Livraison', 'return' => 'Retour', 'time' => 'Temps moyen',
        'handled' => 'Traitées', 'confirmed' => 'Confirmées', 'failed' => 'En échec',
    ],
    'percent' => ':value %',
    'hours' => '{1} 1 heure|[2,*] :count heures',
    'days' => ':count jours',
];
