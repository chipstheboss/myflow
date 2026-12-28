<?php

/*
 * TO REVIEW BY A NATIVE SPEAKER of Moroccan Darija: nobody has checked these texts yet.
 * Sellers see "à relire" beside each one. After the review, correct them and set DARIJA_REVIEWED to true in App\Automations\Starters.
 * One text for each key of messages.php that App\Automations\Starters offers.
 */
return [
    'yes' => 'نعم، كنأكد',
    'no' => 'لا، كنلغي',
    'change' => 'بغيت نبدل المنتج',
    'call' => 'عيطو ليا',
    'confirm' => 'السلام {client}، معاك {boutique}. واش كتأكد الطلبية ديالك {commande} بـ {total} باش نوجدوها ليك؟',
    'confirm_details' => 'السلام {client}، شكرا على الطلبية ديالك من {boutique}: {produit}، {total}، التوصيل ل {ville}. واش كتأكد؟',
    'reminder' => 'السلام {client}، باقي كنتسناو الجواب ديالك باش نوجدو الطلبية {commande} بـ {total}. واش كتأكدها؟',
    'hello' => 'السلام {client}، معاك {boutique}. توصلنا بالطلبية ديالك {commande}. شكرا!',
    'after_cancel' => 'السلام {client}، الطلبية ديالك {commande} تلغات. مرحبا بيك عند {boutique} فأي وقت!',
    'parcel_created' => 'السلام {client}، الطلبية ديالك {commande} واجدة. رقم التتبع: {suivi}. شكرا!',
    'out_for_delivery' => 'السلام {client}، الكولية ديالك من {boutique} فالطريق. وجد {total} للموزع.',
    'thanks' => 'شكرا {client} على الطلبية ديالك من {boutique}. نتشاوفو قريب!',
    'failed' => 'السلام {client}، الموزع ما قدرش يوصل ليك الكولية ديال {boutique}. إمتى تكون موجود؟',
    'returned' => 'السلام {client}، الكولية ديالك من {boutique} رجعات لعندنا. واش بغيتي نعاودو نصيفطوها ليك؟',

    'amount' => ':total درهم',
    // When the order does not say it
    'missing' => [
        'client' => 'عزيزي الزبون',
        'boutique' => 'المتجر ديالنا',
        'commande' => 'الجديدة',
        'produit' => 'المنتج ديالك',
        'total' => 'المبلغ المتفق عليه',
        'ville' => 'المدينة ديالك',
        'livreur' => 'الموزع ديالنا',
        'suivi' => 'غادي نصيفطوه ليك من بعد',
    ],
];
