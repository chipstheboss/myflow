<?php

namespace App\Automations;

use App\Models\Order;
use App\Models\Parcel;
use App\Models\Seller;
use App\Support\Text;

/** Messages are saved with words like {client}. The seller only ever sees [nom du client]. */
class Words
{
    /** @return array<string, string> {client} => [nom du client] */
    public static function all(): array
    {
        return collect(Definition::PLACEHOLDERS)->mapWithKeys(fn ($word) => [$word => '['.__('editor.words.'.trim($word, '{}')).']'])->all();
    }

    public static function show(string $text): string
    {
        return strtr($text, self::all());
    }

    public static function read(string $text): string
    {
        return str_ireplace(array_values(self::all()), array_keys(self::all()), $text);
    }

    /** A word changed by accident would reach the customer as it is. */
    public static function unknown(string $text): bool
    {
        return preg_match('/\[[^\]]*\]/u', $text) === 1;
    }

    /** As a customer would read it. */
    public static function example(string $text, Seller $seller, bool $forSeller = false): string
    {
        return Text::fill($text, self::exampleOrder($seller), $forSeller);
    }

    public static function exampleOrder(Seller $seller): Order
    {
        $order = new Order(['customer_name' => __('editor.example.name'), 'number' => 'EL-1024', 'city' => 'Rabat', 'total' => '249.00', 'tracking_number' => 'AB123456', 'items' => [['name' => __('editor.example.product'), 'quantity' => 1]]]);
        $order->setRelation('seller', $seller)->setRelation('parcel', $seller->courier === null ? null : new Parcel(['company' => $seller->courier]));

        return $order;
    }
}
