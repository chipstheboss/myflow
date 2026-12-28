<?php

namespace App\Automations;

use App\Enums\OrderEventType;

/** Texts to start from, in French and Darija. The Darija ones are not reviewed yet: see lang/fr/darija.php. */
class Starters
{
    /** Set it to true once a native speaker has corrected lang/fr/darija.php. */
    private const DARIJA_REVIEWED = false;

    /** @return list<array{language: string, review: bool, text: string, buttons: array<string, string>}> */
    public static function for(string $do, ?OrderEventType $event): array
    {
        $found = [];
        foreach (self::keys($do, $event) as $key) {
            foreach (['french' => 'messages', 'darija' => 'darija'] as $language => $file) {
                $found[] = [
                    'language' => $language,
                    'review' => $language === 'darija' && ! self::DARIJA_REVIEWED,
                    'text' => __("$file.$key"),
                    'buttons' => $do === 'ask' ? ['yes' => __("$file.yes"), 'no' => __("$file.no"), 'change' => __("$file.change"), 'call' => __("$file.call")] : [],
                ];
            }
        }

        return $found;
    }

    /** @return list<string> the best one first */
    public static function keys(string $do, ?OrderEventType $event): array
    {
        return match (true) {
            $do === 'ask' => $event === OrderEventType::NoAnswer ? ['reminder', 'confirm'] : ['confirm', 'confirm_details', 'reminder'],
            $do !== 'send_message' => [],
            default => [match ($event) {
                OrderEventType::CustomerCancelled => 'after_cancel',
                OrderEventType::ParcelCreated => 'parcel_created',
                OrderEventType::OutForDelivery => 'out_for_delivery',
                OrderEventType::Delivered => 'thanks',
                OrderEventType::DeliveryFailed => 'failed',
                OrderEventType::ParcelReturned => 'returned',
                default => 'hello',
            }],
        };
    }
}
